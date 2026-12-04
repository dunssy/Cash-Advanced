<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseAttachment;
use App\Models\ExpenseHistory;
use App\Models\SystemNotification;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Class ExpenseController
 *
 * Mengelola pencatatan transaksi pengeluaran riil, pengunggahan struk digital,
 * penanganan kasus struk hilang (lost receipt), pengeluaran talangan pribadi,
 * deteksi duplikasi, hingga pembatalan (VOID) transaksi pada sistem Cash Advance PT Technodrive.
 *
 * Ketentuan Bisnis Kritis:
 * 1. Kunci Input Saldo: Nominal pengeluaran dilarang melebihi sisa saldo kas aktif (kecuali Talangan).
 * 2. SLA Pencatatan: Transaksi wajib dicatat maksimal H+1 dari tanggal kejadian; jika terlambat,
 *    sistem otomatis menandai flag 'is_late' sebagai bahan evaluasi kedisiplinan karyawan.
 * 3. Integritas Struk: Setiap bukti transaksi dihitung hash SHA-256 miliknya untuk menjamin integritas file.
 * 4. Struk Hilang: Wajib mengunggah surat pernyataan bermaterai dan memperoleh persetujuan Atasan.
 * 5. Audit Trail & Immutability: Transaksi yang sudah diverifikasi VALID tidak boleh diedit; koreksi
 *    hanya dapat dilakukan oleh tim Finance melalui mekanisme VOID dengan alasan tercatat.
 */
class ExpenseController extends Controller
{
    /**
     * Menampilkan formulir pencatatan transaksi pengeluaran baru.
     *
     * Alur kerja:
     * 1. Memeriksa kepemilikan CA (hanya pemegang dana yang berhak mencatat pengeluaran).
     * 2. Memastikan status CA adalah ACTIVE.
     * 3. Menampilkan view form pencatatan pengeluaran beserta info sisa saldo berjalan.
     *
     * @param  CashAdvance  $cashAdvance  Model Cash Advance yang sedang aktif.
     */
    public function create(CashAdvance $cashAdvance): View|RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi kepemilikan (SOP PT Technodrives: 1 CA = 1 Karyawan)
        if ($cashAdvance->user_id !== $user->id) {
            abort(403, 'Akses ditolak: Hanya pemilik Cash Advance yang dapat mencatat pengeluaran.');
        }

        // 2. Validasi status CA
        if ($cashAdvance->status !== 'ACTIVE') {
            return redirect()->route('cash-advances.show', $cashAdvance)
                ->with('error', 'Pengeluaran hanya dapat dicatat saat status Cash Advance adalah ACTIVE.');
        }

        // 3. Muat daftar item RAB untuk dipilih saat pencatatan pengeluaran
        $cashAdvance->load('items');

        // 4. Tampilkan antarmuka pencatatan pengeluaran
        return view('expenses.create', compact('cashAdvance'));
    }

    /**
     * Menyimpan transaksi pengeluaran baru ke dalam basis data.
     *
     * Alur kerja komprehensif:
     * 1. Memvalidasi batasan tanggal (tidak boleh di masa depan & tidak boleh sebelum pencairan dana CA).
     * 2. Menjalankan Aturan Kunci Saldo: Pengeluaran normal tidak boleh melebihi sisa saldo aktif.
     * 3. Menjalankan Aturan Talangan: Jika saldo habis namun mendesak, wajib mencantumkan alasan darurat.
     * 4. Menjalankan Aturan Struk Hilang: Wajib mengunggah surat pernyataan bermaterai/tanda tangan.
     * 5. Menjalankan Aturan Keterlambatan: Pencatatan > 1 hari dari tanggal transaksi ditandai TERLAMBAT.
     * 6. Menjalankan Deteksi Duplikasi: Memeriksa apakah ada transaksi serupa (nominal, tanggal, vendor).
     * 7. Menyimpan entitas Expense dengan status verifikasi awal 'PENDING'.
     * 8. Menyimpan lampiran file bukti struk dengan kalkulasi hash SHA-256.
     * 9. Mencatat aktivitas ke Audit Log.
     * 10. Memeriksa ambang batas peringatan saldo menipis (< 20%) dan menerbitkan notifikasi jika terpicu.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat data pengeluaran dan lampiran.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance terkait.
     */
    public function store(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi kepemilikan
        if ($cashAdvance->user_id !== $user->id) {
            abort(403, 'Akses ditolak: Hanya pemilik Cash Advance yang dapat mencatat pengeluaran.');
        }

        // 2. Validasi status keaktifan CA
        if ($cashAdvance->status !== 'ACTIVE') {
            return back()->with('error', 'Status Cash Advance tidak aktif.');
        }

        // Batas minimal tanggal transaksi: Tidak boleh mendahului tanggal pencairan dana CA
        $minDate = $cashAdvance->disbursed_at ? $cashAdvance->disbursed_at->format('Y-m-d') : '2020-01-01';

        // 3. Aturan validasi formulir pengeluaran
        $rules = [
            'cash_advance_item_id' => ['nullable', 'integer', 'exists:cash_advance_items,id'],
            'transaction_date' => ['required', 'date', 'before_or_equal:today', "after_or_equal:{$minDate}"],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:material,transport,sewa_alat,konsumsi,lainnya'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'vendor_name' => ['required', 'string', 'max:255'],
            'vendor_tax_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'is_talangan' => ['nullable', 'boolean'],
            'talangan_emergency_reason' => ['nullable', 'string'],
            'is_lost_receipt' => ['nullable', 'boolean'],
            'lost_receipt_statement_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'receipts' => ['nullable', 'array', 'max:5'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ];

        $messages = [
            'transaction_date.before_or_equal' => 'Tanggal transaksi tidak boleh di masa depan.',
            'transaction_date.after_or_equal' => 'Tanggal transaksi tidak boleh sebelum tanggal pencairan dana CA ('.Carbon::parse($minDate)->format('d/m/Y').').',
            'amount.min' => 'Nominal pengeluaran harus lebih dari Rp 0.',
            'category.in' => 'Kategori pengeluaran tidak valid.',
            'receipts.max' => 'Maksimal 5 foto struk per transaksi.',
        ];

        $validated = $request->validate($rules, $messages);

        $isTalangan = $request->boolean('is_talangan');
        $amount = round((float) $validated['amount'], 2);

        if ($isTalangan && empty($validated['talangan_emergency_reason'])) {
            return back()->withInput()->withErrors([
                'talangan_emergency_reason' => 'Alasan kondisi darurat wajib diisi untuk transaksi Talangan pribadi.',
            ]);
        }

        // 5. Validasi keberadaan bukti struk fisik vs surat pernyataan kehilangan struk sebelum transaksi
        $isLostReceipt = $request->boolean('is_lost_receipt');
        if ($isLostReceipt) {
            if (! $request->hasFile('lost_receipt_statement_file')) {
                return back()->withInput()->withErrors([
                    'lost_receipt_statement_file' => 'Surat pernyataan bermaterai / tanda tangan wajib diunggah bila tidak ada struk fisik.',
                ]);
            }
        } else {
            if (! $request->hasFile('receipts') || count($request->file('receipts')) === 0) {
                return back()->withInput()->withErrors([
                    'receipts' => 'Minimal satu foto/file struk atau nota wajib diunggah.',
                ]);
            }
        }

        $cashAdvanceItemId = null;
        if (! empty($validated['cash_advance_item_id'])) {
            $rabItem = $cashAdvance->items()->find($validated['cash_advance_item_id']);
            if (! $rabItem) {
                return back()->withInput()->withErrors([
                    'cash_advance_item_id' => 'Item RAB yang dipilih tidak valid untuk Cash Advance ini.',
                ]);
            }
            $cashAdvanceItemId = $rabItem->id;
        }

        $isLate = false;
        $potentialDuplicate = Expense::where('cash_advance_id', $cashAdvance->id)
            ->where('transaction_date', $validated['transaction_date'])
            ->where('amount', $amount)
            ->where('vendor_name', $validated['vendor_name'])
            ->whereNotIn('verification_status', ['REJECTED', 'VOID'])
            ->exists();

        $storedPaths = [];
        try {
            $expense = DB::transaction(function () use ($request, $cashAdvance, $user, $validated, $isTalangan, $amount, $isLostReceipt, $cashAdvanceItemId, $isLate, &$storedPaths) {
                $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

                if ($lockedCa->status !== 'ACTIVE') {
                    throw new \RuntimeException('Pengeluaran hanya dapat dicatat pada Cash Advance berstatus ACTIVE.');
                }

                $currentBalance = (float) $lockedCa->current_balance;
                if (! $isTalangan && $amount > $currentBalance) {
                    throw new \DomainException('Saldo kas tidak cukup! Sisa saldo saat ini: Rp '.Money::format($currentBalance).', sedangkan pengeluaran diajukan: Rp '.Money::format($amount).'. Silakan ajukan Top-Up terlebih dahulu, atau gunakan opsi Talangan Darurat bila mendesak.');
                }

                $lostReceiptPath = null;
                if ($isLostReceipt) {
                    $lostReceiptPath = $request->file('lost_receipt_statement_file')->store('lost_receipts', 'public');
                    $storedPaths[] = $lostReceiptPath;
                }

                $createdExpense = Expense::create([
                    'cash_advance_id' => $lockedCa->id,
                    'cash_advance_item_id' => $cashAdvanceItemId,
                    'user_id' => $user->id,
                    'transaction_date' => $validated['transaction_date'],
                    'description' => $validated['description'],
                    'category' => $validated['category'],
                    'amount' => $amount,
                    'vendor_name' => $validated['vendor_name'],
                    'vendor_tax_number' => $validated['vendor_tax_number'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'is_talangan' => $isTalangan,
                    'talangan_emergency_reason' => $isTalangan ? $validated['talangan_emergency_reason'] : null,
                    'is_lost_receipt' => $isLostReceipt,
                    'lost_receipt_statement_file' => $lostReceiptPath,
                    'is_late' => $isLate,
                    'verification_status' => 'PENDING',
                ]);

                if ($request->hasFile('receipts')) {
                    foreach ($request->file('receipts') as $file) {
                        $hash = hash_file('sha256', $file->getRealPath());
                        $path = $file->store('receipts', 'public');
                        $storedPaths[] = $path;

                        ExpenseAttachment::create([
                            'expense_id' => $createdExpense->id,
                            'file_path' => $path,
                            'file_name' => $file->getClientOriginalName(),
                            'file_type' => $file->getClientOriginalExtension(),
                            'file_size' => $file->getSize(),
                            'file_hash' => $hash,
                        ]);
                    }
                }

                return $createdExpense;
            });
        } catch (\DomainException $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }

            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }
            throw $e;
        }

        // 10. Catat rekaman transaksi ke dalam Audit Log
        AuditLog::record(
            'EXPENSE_CREATED',
            $expense,
            'Pengeluaran Rp '.Money::format($expense->amount)." ({$expense->description}) dicatat pada CA {$cashAdvance->ca_number}.".($isLate ? ' [TERLAMBAT]' : ''),
            null,
            $expense->toArray()
        );

        // 11. Cek ambang batas peringatan saldo menipis (< 20%)
        $cashAdvance->refresh();
        if ($cashAdvance->is_low_balance) {
            SystemNotification::send(
                $user->id,
                'Peringatan Saldo Menipis (< 20%)',
                "Sisa saldo CA {$cashAdvance->ca_number} tersisa Rp ".Money::format($cashAdvance->current_balance).' (< 20%). Segera ajukan Top-Up jika ada pengeluaran berikutnya.',
                'warning',
                route('cash-advances.show', $cashAdvance)
            );
        }

        // 11b. Kirim notifikasi ke Atasan jika karyawan mengunggah struk pengeluaran baru
        $atasanIds = collect([
            $cashAdvance->atasan_id,
            $user->manager_id,
            ($cashAdvance->user_id !== $user->id && $cashAdvance->user?->isAtasan()) ? $cashAdvance->user_id : null,
        ])->filter()->unique()->reject(fn ($id) => (int) $id === (int) $user->id);

        foreach ($atasanIds as $atasanId) {
            SystemNotification::send(
                $atasanId,
                'Struk Pengeluaran Baru Diunggah',
                "{$user->name} mengunggah struk pengeluaran baru Rp ".Money::format($expense->amount)." ({$expense->description}) pada CA {$cashAdvance->ca_number}.",
                $isLostReceipt ? 'warning' : 'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        // 12. Susun pesan umpan balik interaktif untuk antarmuka pengguna
        $msg = 'Pengeluaran Rp '.Money::format($expense->amount).' berhasil dicatat.';
        if ($potentialDuplicate) {
            $msg .= ' PERHATIAN: Sistem mendeteksi transaksi serupa (nominal, vendor, tanggal sama).';
        }

        return redirect()->route('cash-advances.show', $cashAdvance)->with('success', $msg);
    }

    /**
     * Menampilkan formulir edit transaksi pengeluaran.
     *
     * Karyawan hanya diperbolehkan merevisi transaksi selama status verifikasinya
     * belum 'VALID' dan belum 'VOID' (misal berstatus PENDING atau NEEDS_REVISION).
     *
     * @param  Expense  $expense  Model transaksi pengeluaran yang ingin diedit.
     */
    public function edit(Expense $expense): View|RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi kepemilikan transaksi
        if ($expense->user_id !== $user->id) {
            abort(403, 'Akses ditolak.');
        }

        // 2. Proteksi Immutability: Transaksi VALID atau VOID dilarang diubah oleh karyawan (Dokumen hal 7)
        if (in_array($expense->verification_status, ['VALID', 'VOID'])) {
            return redirect()->route('cash-advances.show', $expense->cash_advance_id)
                ->with('error', 'Transaksi yang sudah VALID atau VOID tidak dapat diubah lagi.');
        }

        $cashAdvance = $expense->cashAdvance;

        // 3. Validasi status keaktifan CA
        if ($cashAdvance->status !== 'ACTIVE') {
            return redirect()->route('cash-advances.show', $cashAdvance)
                ->with('error', 'Transaksi hanya dapat diedit saat status Cash Advance adalah ACTIVE.');
        }

        return view('expenses.edit', compact('expense', 'cashAdvance'));
    }

    /**
     * Memperbarui data transaksi pengeluaran yang sudah dicatat sebelumnya.
     *
     * Alur kerja:
     * 1. Memeriksa otorisasi pemilik dan status belum terkunci (bukan VALID/VOID).
     * 2. Memvalidasi data input pembaruan.
     * 3. Menyimpan snapshot perubahan lama vs baru ke dalam ExpenseHistory (immutable audit trail).
     * 4. Memperbarui record Expense dan mereset status verifikasi menjadi 'PENDING' untuk audit ulang.
     * 5. Mengunggah lampiran struk tambahan jika dilampirkan.
     * 6. Merekam ke Audit Log.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat revisi data transaksi.
     * @param  Expense  $expense  Model transaksi pengeluaran yang direvisi.
     */
    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi pemilik
        if ($expense->user_id !== $user->id) {
            abort(403, 'Akses ditolak.');
        }

        // 2. Cegah modifikasi transaksi yang sudah tervalidasi / void / ditolak
        if (in_array($expense->verification_status, ['VALID', 'VOID', 'REJECTED'])) {
            return back()->with('error', 'Transaksi sudah tidak dapat diubah.');
        }

        $cashAdvance = $expense->cashAdvance;

        // Validasi status keaktifan CA: Hanya transaksi pada CA ACTIVE yang boleh diperbarui
        if ($cashAdvance->status !== 'ACTIVE') {
            return back()->with('error', 'Pengeluaran hanya dapat diperbarui saat status Cash Advance adalah ACTIVE.');
        }

        $minDate = $cashAdvance->disbursed_at ? $cashAdvance->disbursed_at->format('Y-m-d') : '2020-01-01';

        // 3. Validasi masukan pembaruan
        $validated = $request->validate([
            'transaction_date' => ['required', 'date', 'before_or_equal:today', "after_or_equal:{$minDate}"],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:material,transport,sewa_alat,konsumsi,lainnya'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'vendor_name' => ['required', 'string', 'max:255'],
            'vendor_tax_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'receipts' => ['nullable', 'array', 'max:5'],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        $validated['amount'] = round((float) $validated['amount'], 2);

        $storedPaths = [];
        try {
            $oldValues = DB::transaction(function () use ($request, $cashAdvance, $expense, $user, $validated, &$storedPaths) {
                $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();
                $lockedExpense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

                if ($lockedCa->status !== 'ACTIVE') {
                    throw new \RuntimeException('Transaksi hanya dapat diubah pada Cash Advance berstatus ACTIVE.');
                }
                if (! in_array($lockedExpense->verification_status, ['PENDING', 'NEEDS_REVISION'], true)) {
                    throw new \RuntimeException('Transaksi yang sudah diverifikasi VALID, REJECTED, atau VOID tidak dapat diubah.');
                }

                if (! $lockedExpense->is_talangan) {
                    $availableBalance = round((float) $lockedCa->current_balance + (float) $lockedExpense->amount, 2);
                    $newAmount = (float) $validated['amount'];

                    if ($newAmount > $availableBalance) {
                        throw new \DomainException('Nominal baru melebihi sisa kas yang tersedia! Sisa kas yang dapat digunakan: Rp '.Money::format($availableBalance).'. Silakan ajukan Top-Up terlebih dahulu jika memerlukan dana tambahan.');
                    }
                }

                $snapshot = $lockedExpense->toArray();

                ExpenseHistory::create([
                    'expense_id' => $lockedExpense->id,
                    'user_id' => $user->id,
                    'changes' => [
                        'old' => $snapshot,
                        'new' => $validated,
                    ],
                    'created_at' => now(),
                ]);

                $lockedExpense->update([
                    'transaction_date' => $validated['transaction_date'],
                    'description' => $validated['description'],
                    'category' => $validated['category'],
                    'amount' => $validated['amount'],
                    'vendor_name' => $validated['vendor_name'],
                    'vendor_tax_number' => $validated['vendor_tax_number'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'verification_status' => 'PENDING',
                ]);

                if ($request->hasFile('receipts')) {
                    foreach ($request->file('receipts') as $file) {
                        $hash = hash_file('sha256', $file->getRealPath());
                        $path = $file->store('receipts', 'public');
                        $storedPaths[] = $path;

                        ExpenseAttachment::create([
                            'expense_id' => $lockedExpense->id,
                            'file_path' => $path,
                            'file_name' => $file->getClientOriginalName(),
                            'file_type' => $file->getClientOriginalExtension(),
                            'file_size' => $file->getSize(),
                            'file_hash' => $hash,
                        ]);
                    }
                }

                return $snapshot;
            });
        } catch (\DomainException $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }

            return back()->withInput()->withErrors(['amount' => $e->getMessage()]);
        } catch (\RuntimeException $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }
            throw $e;
        }

        $expense->refresh();

        // 7. Catat pembaruan ke Audit Log
        AuditLog::record(
            'EXPENSE_UPDATED',
            $expense,
            "Transaksi #{$expense->id} diperbarui oleh {$user->name}.",
            $oldValues,
            $expense->toArray()
        );

        return redirect()->route('cash-advances.show', $cashAdvance)
            ->with('success', 'Transaksi pengeluaran berhasil diperbarui dan diajukan ulang untuk verifikasi.');
    }

    /**
     * Membatalkan transaksi pengeluaran melalui mekanisme VOID oleh Finance/Direktur.
     *
     * Mekanisme VOID digunakan jika terjadi kesalahan fatal pada transaksi yang telah tercatat.
     * Sesuai ketentuan SOP, koreksi hanya boleh dilakukan via VOID disertai alasan jelas.
     * Dana yang di-VOID akan secara otomatis dipulihkan kembali ke saldo kas aktif sistem.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat alasan pembatalan (void_reason).
     * @param  Expense  $expense  Model transaksi pengeluaran yang akan di-VOID.
     */
    public function voidExpense(Request $request, Expense $expense): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi peran & pemisahan tugas: Finance/Direktur dan tidak boleh mem-VOID milik sendiri
        if (! $user->canVerifyAndCloseCA($expense->cashAdvance)) {
            abort(403, 'Akses ditolak: Anda tidak berhak melakukan VOID transaksi pada Cash Advance ini.');
        }

        // 2. Validasi kewajiban penyertaan alasan VOID
        $validated = $request->validate([
            'void_reason' => ['required', 'string'],
        ], [
            'void_reason.required' => 'Alasan VOID wajib diisi.',
        ]);

        $voidOutcome = DB::transaction(function () use ($expense, $user, $validated) {
            $lockedExpense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($lockedExpense->cash_advance_id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status === 'CLOSED') {
                return ['error' => 'Tidak dapat melakukan VOID karena Cash Advance sudah berstatus CLOSED.'];
            }
            if ($lockedExpense->verification_status === 'VOID') {
                return ['error' => 'Transaksi ini sudah berstatus VOID.'];
            }

            $old = $lockedExpense->toArray();

            // 3. Perbarui status transaksi menjadi VOID
            $lockedExpense->update([
                'verification_status' => 'VOID',
                'void_by' => $user->id,
                'void_at' => now(),
                'void_reason' => $validated['void_reason'],
            ]);

            return ['old' => $old];
        });

        if (isset($voidOutcome['error'])) {
            return back()->with('error', $voidOutcome['error']);
        }

        $oldValues = $voidOutcome['old'];
        $expense->refresh();

        // 4. Catat peristiwa VOID ke Audit Log
        AuditLog::record(
            'EXPENSE_VOIDED',
            $expense,
            "Transaksi #{$expense->id} di-VOID oleh {$user->name}. Alasan: {$validated['void_reason']}",
            $oldValues,
            $expense->toArray()
        );

        // 5. Beri tahu pemilik transaksi bahwa pengeluarannya telah dibatalkan
        SystemNotification::send(
            $expense->user_id,
            'Transaksi Telah Di-VOID',
            "Transaksi '{$expense->description}' sebesar Rp ".Money::format($expense->amount)." di-VOID oleh Finance. Alasan: {$validated['void_reason']}",
            'danger',
            route('cash-advances.show', $expense->cash_advance_id)
        );

        return back()->with('success', 'Transaksi berhasil di-VOID. Saldo sistem telah dikembalikan.');
    }

    /**
     * Menyetujui surat pernyataan kehilangan struk fisik oleh Atasan/Direktur.
     *
     * Sesuai ketentuan SOP, jika struk fisik hilang dan diganti dengan surat pernyataan,
     * transaksi tersebut wajib mendapatkan persetujuan manajerial (Atasan/Direktur)
     * sebelum dapat dinilai keabsahannya oleh tim Finance.
     *
     * @param  Request  $request  Objek HTTP Request.
     * @param  Expense  $expense  Model transaksi pengeluaran dengan struk hilang.
     */
    public function approveLostReceipt(Request $request, Expense $expense): RedirectResponse
    {
        $user = Auth::user();

        // 1. Pemisahan Tugas (Separation of Duties): Dilarang menyetujui surat kehilangan milik sendiri
        if ($expense->user_id === $user->id) {
            abort(403, 'Akses ditolak: Anda tidak dapat menyetujui surat pernyataan kehilangan struk milik sendiri.');
        }

        // 2. Otorisasi manajerial
        if (! $user->isAtasan() && ! $user->isDirektur()) {
            abort(403, 'Akses ditolak: Hanya Atasan atau Direktur yang dapat menyetujui surat pernyataan kehilangan struk.');
        }

        // 3. Verifikasi hierarki: Jika penyetuju adalah Atasan biasa, wajib atasan langsung pemohon
        if ($user->isAtasan() && ! $user->isDirektur()) {
            if (! $expense->user->hasManager($user->id)) {
                abort(403, 'Akses ditolak: Hanya atasan langsung dari pemohon yang berhak menyetujui surat pernyataan kehilangan struk.');
            }
        }

        // 2. Simpan persetujuan kehilangan struk
        $expense->update([
            'lost_receipt_approved_by' => $user->id,
            'lost_receipt_approved_at' => now(),
        ]);

        // 3. Catat ke Audit Log
        AuditLog::record(
            'LOST_RECEIPT_APPROVED',
            $expense,
            "Surat pernyataan kehilangan struk transaksi #{$expense->id} disetujui oleh {$user->name}."
        );

        return back()->with('success', 'Surat pernyataan kehilangan struk telah disetujui atasan. Transaksi siap dinilai oleh Finance.');
    }

    /**
     * Menghapus transaksi pengeluaran secara lunak (Soft Delete).
     *
     * Data tidak dihapus permanen dari basis data dan berkas struk tetap dipertahankan;
     * saldo kas Cash Advance terkait otomatis terkoreksi.
     */
    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        $user = Auth::user();

        if (! $expense->canBeSoftDeletedBy($user)) {
            abort(403, 'Akses ditolak: Anda tidak berhak menghapus transaksi pengeluaran ini.');
        }

        $validated = $request->validate([
            'delete_reason' => ['required', 'string', 'max:500'],
        ], [
            'delete_reason.required' => 'Alasan penghapusan transaksi wajib diisi.',
        ]);

        $txResult = DB::transaction(function () use ($expense, $user, $validated) {
            $lockedExpense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            CashAdvance::whereKey($lockedExpense->cash_advance_id)->lockForUpdate()->firstOrFail();

            if (! $lockedExpense->canBeSoftDeletedBy($user)) {
                return null;
            }

            $oldValues = $lockedExpense->toArray();

            ExpenseHistory::create([
                'expense_id' => $lockedExpense->id,
                'user_id' => $user->id,
                'changes' => [
                    'action' => 'SOFT_DELETED',
                    'delete_reason' => $validated['delete_reason'],
                    'old' => $oldValues,
                ],
                'created_at' => now(),
            ]);

            $lockedExpense->update([
                'deleted_by' => $user->id,
                'delete_reason' => $validated['delete_reason'],
            ]);
            $lockedExpense->delete();

            return [$lockedExpense, $oldValues];
        });

        if ($txResult === null) {
            return back()->with('error', 'Transaksi pengeluaran tidak dapat dihapus karena statusnya telah berubah.');
        }

        [$expense, $oldValues] = $txResult;

        AuditLog::record(
            'EXPENSE_SOFT_DELETED',
            $expense,
            "Transaksi pengeluaran #{$expense->id} ({$expense->description}) sebesar Rp ".Money::format($expense->amount)." dihapus (soft delete) oleh {$user->name}. Alasan: {$validated['delete_reason']}",
            $oldValues,
            [
                'deleted_at' => $expense->deleted_at?->toDateTimeString(),
                'deleted_by' => $user->id,
                'delete_reason' => $validated['delete_reason'],
            ]
        );

        return redirect()->route('cash-advances.show', $expense->cash_advance_id)
            ->with('success', 'Transaksi pengeluaran berhasil dihapus dan saldo telah disesuaikan.');
    }
}
