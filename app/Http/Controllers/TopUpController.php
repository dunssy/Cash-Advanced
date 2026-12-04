<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\SystemNotification;
use App\Models\SystemSetting;
use App\Models\TopUp;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Class TopUpController
 *
 * Mengelola siklus pengajuan, persetujuan bertingkat (multi-tier approval),
 * hingga pencairan penambahan saldo (Top-Up) pada Cash Advance aktif di PT Technodrive.
 *
 * Alur Bisnis Top-Up:
 * 1. Pengajuan oleh Karyawan ketika saldo kas di lapangan menipis sebelum proyek selesai.
 * 2. Evaluasi Ambang Batas:
 *    - Bila nominal <= batas nominal (Rp 5.000.000), persentase <= 50% nilai awal CA,
 *      dan frekuensi pengajuan belum melampaui batas (2x), maka alur persetujuan:
 *      Atasan Langsung -> Tim Finance -> Pencairan.
 *    - Bila melampaui salah satu ambang batas di atas, maka sistem secara otomatis menandai
 *      bahwa pengajuan memerlukan Persetujuan Direktur (Tahap 3) sebelum dapat dicairkan.
 * 3. Pencairan dana oleh Finance yang otomatis menambahkan saldo aktif CA berjalan.
 */
class TopUpController extends Controller
{
    /**
     * Mengajukan penambahan saldo (Top-Up) untuk Cash Advance yang sedang aktif.
     *
     * Alur kerja:
     * 1. Memeriksa kepemilikan CA (hanya pemegang CA yang dapat meminta Top-Up).
     * 2. Memastikan status CA adalah ACTIVE.
     * 3. Memvalidasi nominal pengajuan (minimal Rp 50.000) dan alasan kebutuhan dana.
     * 4. Memeriksa kriteria eskalasi ke Direktur (nominal > ambang, % > ambang, atau jumlah pengajuan >= limit).
     * 5. Menyimpan pengajuan Top-Up dengan status awal PENDING_ATASAN.
     * 6. Mencatat ke Audit Log dan menerbitkan notifikasi ke Atasan langsung pemohon.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat nominal dan alasan top-up.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance terkait.
     */
    public function store(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi: Hanya pemegang CA yang berhak mengajukan penambahan saldo
        if ($cashAdvance->user_id !== $user->id) {
            abort(403, 'Akses ditolak: Hanya pemegang Cash Advance yang dapat mengajukan Top-Up.');
        }

        // 2. Validasi Status CA: Hanya CA yang sedang ACTIVE yang dapat ditambah saldonya
        if ($cashAdvance->status !== 'ACTIVE') {
            return back()->with('error', 'Top-Up hanya dapat diajukan untuk Cash Advance yang berstatus ACTIVE.');
        }

        // Cegah pengajuan ganda / bypass eskalasi bertingkat (hanya boleh 1 Top-Up pending dalam satu waktu)
        $hasPendingTopup = $cashAdvance->topUps()
            ->whereIn('status', ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR', 'APPROVED'])
            ->exists();

        if ($hasPendingTopup) {
            return back()->with('error', 'Pengajuan ditolak: Masih terdapat pengajuan Top-Up sebelumnya yang sedang dalam proses persetujuan atau pencairan.');
        }

        // 3. Validasi rincian RAB dan alasan kebutuhan
        $validated = $request->validate([
            'reason' => ['required', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.category' => ['required', 'in:material,transport,sewa_alat,konsumsi,lainnya'],
            'items.*.item_name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ], [
            'reason.required' => 'Alasan kebutuhan Top-Up wajib diisi.',
            'items.required' => 'Minimal harus ada 1 item rincian RAB Top-Up.',
            'items.min' => 'Minimal harus ada 1 item rincian RAB Top-Up.',
            'items.*.item_name.required' => 'Nama kebutuhan pada setiap baris RAB wajib diisi.',
            'items.*.quantity.gt' => 'Qty pada setiap baris RAB harus lebih dari 0.',
            'items.*.unit.required' => 'Satuan pada setiap baris RAB wajib diisi.',
            'items.*.unit_price.required' => 'Harga satuan pada setiap baris RAB wajib diisi.',
        ]);

        $preparedItems = [];
        $amount = 0;
        foreach ($validated['items'] as $row) {
            $qty = round((float) $row['quantity'], 2);
            $price = round((float) $row['unit_price'], 2);
            $subtotal = round($qty * $price, 2);
            $amount += $subtotal;
            $preparedItems[] = [
                'category' => $row['category'],
                'item_name' => $row['item_name'],
                'quantity' => $qty,
                'unit' => $row['unit'],
                'unit_price' => $price,
                'subtotal' => $subtotal,
            ];
        }
        $amount = round($amount, 2);

        if ($amount < 1000) {
            return back()->withInput()->withErrors([
                'amount' => 'Total nominal pengajuan Top-Up RAB minimal Rp 1.000.',
            ]);
        }

        $initialCA = (float) ($cashAdvance->approved_amount ?: $cashAdvance->requested_amount);

        // 4. Evaluasi Kebijakan Bisnis: Apakah memerlukan eskalasi Persetujuan Direktur?
        // Parameter diambil dari tabel SystemSetting (dapat dikonfigurasi Super Admin)
        $nominalLimit = (float) SystemSetting::get('topup_nominal_threshold', 5000000);
        $percentLimit = (float) SystemSetting::get('topup_percent_threshold', 50);
        $maxTimesLimit = (int) SystemSetting::get('topup_max_times_before_direktur', 2);

        $initialStatus = ($user->isAtasan() || $user->isFinance() || $user->isDirektur()) ? 'PENDING_DIREKTUR' : 'PENDING_ATASAN';

        // 5. Simpan record Top-Up beserta rincian RAB dalam transaksi terkunci untuk mencegah bypass batas pengajuan
        $topupResult = DB::transaction(function () use ($cashAdvance, $user, $amount, $initialCA, $nominalLimit, $percentLimit, $maxTimesLimit, $validated, $preparedItems, $initialStatus) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'ACTIVE') {
                return ['error' => 'Top-Up hanya dapat diajukan untuk Cash Advance yang berstatus ACTIVE.'];
            }

            $hasPendingTopup = $lockedCa->topUps()
                ->whereIn('status', ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR', 'APPROVED'])
                ->exists();

            if ($hasPendingTopup) {
                return ['error' => 'Pengajuan ditolak: Masih terdapat pengajuan Top-Up sebelumnya yang sedang dalam proses persetujuan atau pencairan.'];
            }

            $existingTopupCount = $lockedCa->topUps()->count();
            $isOverNominal = ($amount > $nominalLimit);
            $isOverPercent = ($initialCA > 0 && ($amount / $initialCA * 100) > $percentLimit);
            $isOverCount = ($existingTopupCount >= $maxTimesLimit);
            $requiresDirektur = ($isOverNominal || $isOverPercent || $isOverCount);

            $createdTopup = TopUp::create([
                'cash_advance_id' => $lockedCa->id,
                'user_id' => $user->id,
                'amount' => $amount,
                'reason' => $validated['reason'],
                'rab_items' => $preparedItems,
                'status' => $initialStatus,
                'requires_direktur_approval' => $requiresDirektur,
            ]);

            return ['topup' => $createdTopup, 'requiresDirektur' => $requiresDirektur];
        });

        if (isset($topupResult['error'])) {
            return back()->with('error', $topupResult['error']);
        }

        $topup = $topupResult['topup'];
        $requiresDirektur = $topupResult['requiresDirektur'];

        // 6. Catat riwayat pengajuan ke Audit Log
        AuditLog::record(
            'TOPUP_REQUESTED',
            $topup,
            'Pengajuan Top-Up Rp '.number_format($amount, 0, ',', '.')." untuk {$cashAdvance->ca_number} diajukan oleh {$user->name}.".($requiresDirektur ? ' (Memerlukan persetujuan Direktur)' : '')
        );

        // 7. Terbitkan notifikasi ke Atasan langsung/bersama (bila pemohon karyawan) & ke seluruh Direktur
        if ($user->isKaryawan()) {
            $managerIds = $user->managers()->pluck('users.id')->toArray();
            if ($user->manager_id && ! in_array((int) $user->manager_id, $managerIds, true)) {
                $managerIds[] = (int) $user->manager_id;
            }
            foreach (array_unique($managerIds) as $mgrId) {
                SystemNotification::send(
                    $mgrId,
                    'Pengajuan Top-Up Dana CA',
                    "Bawahan Anda, {$user->name}, mengajukan Top-Up sebesar Rp ".number_format($amount, 0, ',', '.')." untuk {$cashAdvance->ca_number}.",
                    'info',
                    route('cash-advances.show', $cashAdvance)
                );
            }
        }

        $direkturs = User::where('role', 'direktur')
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->get();
        foreach ($direkturs as $dir) {
            SystemNotification::send(
                $dir->id,
                'Pengajuan Top-Up Dana CA Baru',
                "{$user->name} mengajukan Top-Up sebesar Rp ".number_format($amount, 0, ',', '.')." untuk {$cashAdvance->ca_number}.",
                'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        WhatsAppService::notifyTopUpStage($topUp, 'submitted');

        // 8. Kembalikan ke halaman detail CA dengan pesan konfirmasi
        return back()->with('success', 'Pengajuan Top-Up sebesar Rp '.number_format($amount, 0, ',', '.').' berhasil diajukan.');
    }

    /**
     * Menyetujui pengajuan Top-Up pada Persetujuan Tahap 1 (Atasan Langsung).
     *
     * Alur kerja:
     * 1. Menegakkan pemisahan tugas: Pemohon tidak dapat menyetujui pengajuannya sendiri.
     * 2. Memastikan user memiliki peran Atasan atau Direktur.
     * 3. Memastikan status pengajuan saat ini adalah PENDING_ATASAN.
     * 4. Memperbarui status ke PENDING_FINANCE dan mencatat timestamp persetujuan atasan.
     * 5. Mencatat ke Audit Log dan meneruskan notifikasi ke tim Finance.
     *
     * @param  Request  $request  Objek HTTP Request.
     * @param  TopUp  $topUp  Model TopUp yang akan disetujui.
     */
    public function approveAtasan(Request $request, TopUp $topUp): RedirectResponse
    {
        $user = Auth::user();

        // 1. Pemisahan Tugas (Separation of Duties): Dilarang approve pengajuan sendiri
        if ($topUp->user_id === $user->id) {
            abort(403, 'Akses ditolak: Anda tidak dapat menyetujui pengajuan Top-Up milik sendiri.');
        }

        // 2. Otorisasi peran
        if (! $user->isAtasan() && ! $user->isDirektur()) {
            abort(403, 'Akses ditolak: Hanya Atasan atau Direktur yang dapat menyetujui tahap ini.');
        }

        // Verifikasi hierarki manajerial: Jika Atasan, wajib merupakan atasan langsung pemohon
        if ($user->isAtasan() && ! $user->isDirektur()) {
            if (! $topUp->user->hasManager($user->id)) {
                abort(403, 'Akses ditolak: Anda bukan atasan langsung dari pemohon Top-Up ini.');
            }
        }

        // 3. Validasi status transisi secara atomik dengan lockForUpdate
        $txResult = DB::transaction(function () use ($topUp, $user) {
            $lockedTopUp = TopUp::whereKey($topUp->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($lockedTopUp->cash_advance_id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'ACTIVE') {
                return 'CA_NOT_ACTIVE';
            }

            if ($lockedTopUp->status !== 'PENDING_ATASAN') {
                return 'INVALID_STATUS';
            }

            // 4. Perbarui status ke tahap berikutnya (Tahap 2: Finance)
            $lockedTopUp->update([
                'approved_by_atasan' => $user->id,
                'atasan_approved_at' => now(),
                'status' => 'PENDING_FINANCE',
            ]);

            return $lockedTopUp;
        });

        if ($txResult === 'CA_NOT_ACTIVE') {
            return back()->with('error', 'Cash Advance induk sudah tidak berstatus ACTIVE.');
        }

        if ($txResult === 'INVALID_STATUS') {
            return back()->with('error', 'Status Top-Up saat ini bukan PENDING_ATASAN.');
        }

        $topUp = $txResult;

        // 5. Catat persetujuan tahap 1 ke Audit Log
        AuditLog::record(
            'TOPUP_APPROVED_ATASAN',
            $topUp,
            "Top-Up #{$topUp->id} disetujui Atasan ({$user->name}). Status beralih ke PENDING_FINANCE."
        );

        // 6. Notifikasi kepada seluruh tim Finance untuk peninjauan anggaran/ketersediaan kas
        $finances = User::where('role', 'finance')->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Persetujuan Top-Up Tahap 2 (Finance)',
                "Top-Up {$topUp->cashAdvance->ca_number} Rp ".number_format($topUp->amount, 0, ',', '.').' telah disetujui Atasan dan menunggu approval Finance.',
                'info',
                route('cash-advances.show', $topUp->cash_advance_id)
            );
        }

        WhatsAppService::notifyTopUpStage($topUp, 'atasan_approved');

        return back()->with('success', 'Top-Up tahap 1 (Atasan) berhasil disetujui.');
    }

    /**
     * Menyetujui pengajuan Top-Up pada Persetujuan Tahap 2 (Tim Finance).
     *
     * Alur kerja:
     * 1. Menegakkan pemisahan tugas.
     * 2. Memastikan user memiliki peran Finance atau Direktur.
     * 3. Memastikan status pengajuan adalah PENDING_FINANCE.
     * 4. Menentukan rute status berikutnya:
     *    - Jika `requires_direktur_approval` bernilai true, status beralih ke PENDING_DIREKTUR.
     *    - Jika false, status beralih ke APPROVED (disetujui penuh & siap dicairkan).
     * 5. Mencatat ke Audit Log dan mengirim notifikasi sesuai eskalasi.
     *
     * @param  Request  $request  Objek HTTP Request.
     * @param  TopUp  $topUp  Model TopUp yang akan diverifikasi Finance.
     */
    public function approveFinance(Request $request, TopUp $topUp): RedirectResponse
    {
        $user = Auth::user();

        // 1. Pemisahan tugas
        if ($topUp->user_id === $user->id) {
            abort(403, 'Akses ditolak: Anda tidak dapat menyetujui pengajuan milik sendiri.');
        }

        // 2. Otorisasi peran Finance / Direktur
        if (! $user->isFinance() && ! $user->isDirektur()) {
            abort(403, 'Akses ditolak: Hanya tim Finance atau Direktur yang dapat menyetujui tahap ini.');
        }

        // 3. Validasi status transisi secara atomik dengan lockForUpdate
        $txResult = DB::transaction(function () use ($topUp, $user) {
            $lockedTopUp = TopUp::whereKey($topUp->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($lockedTopUp->cash_advance_id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'ACTIVE') {
                return 'CA_NOT_ACTIVE';
            }

            if ($lockedTopUp->status !== 'PENDING_FINANCE') {
                return 'INVALID_STATUS';
            }

            // 4. Tentukan apakah perlu eskalasi ke Direktur atau langsung APPROVED
            $nextStatus = $lockedTopUp->requires_direktur_approval ? 'PENDING_DIREKTUR' : 'APPROVED';

            $lockedTopUp->update([
                'approved_by_finance' => $user->id,
                'finance_approved_at' => now(),
                'status' => $nextStatus,
            ]);

            return [$lockedTopUp, $nextStatus];
        });

        if ($txResult === 'CA_NOT_ACTIVE') {
            return back()->with('error', 'Cash Advance induk sudah tidak berstatus ACTIVE.');
        }

        if ($txResult === 'INVALID_STATUS') {
            return back()->with('error', 'Status Top-Up saat ini bukan PENDING_FINANCE.');
        }

        [$topUp, $nextStatus] = $txResult;

        // 5. Catat ke Audit Log
        AuditLog::record(
            'TOPUP_APPROVED_FINANCE',
            $topUp,
            "Top-Up #{$topUp->id} disetujui Finance ({$user->name}). Status beralih ke {$nextStatus}."
        );

        // 6. Jika perlu eskalasi ke Direktur, kirimkan notifikasi khusus ke Direktur
        if ($nextStatus === 'PENDING_DIREKTUR') {
            $direkturs = User::where('role', 'direktur')->get();
            foreach ($direkturs as $dir) {
                SystemNotification::send(
                    $dir->id,
                    'Persetujuan Top-Up Khusus (Direktur)',
                    "Top-Up {$topUp->cashAdvance->ca_number} melebihi batas (Rp ".number_format($topUp->amount, 0, ',', '.').') dan membutuhkan persetujuan Direktur.',
                    'warning',
                    route('cash-advances.show', $topUp->cash_advance_id)
                );
            }
        }

        WhatsAppService::notifyTopUpStage($topUp, 'finance_approved');

        return back()->with('success', $nextStatus === 'APPROVED'
            ? 'Top-Up telah disetujui penuh dan siap dicairkan oleh Finance.'
            : 'Top-Up disetujui Finance dan diteruskan ke Direktur (melebihi batas ambang kebijakan).');
    }

    /**
     * Menyetujui pengajuan Top-Up bernominal besar / melampaui ambang batas oleh Direktur.
     *
     * Alur kerja:
     * 1. Memastikan otorisasi peran eksklusif Direktur.
     * 2. Menegakkan pemisahan tugas.
     * 3. Memperbarui status Top-Up menjadi APPROVED.
     * 4. Mencatat persetujuan eksekutif ke Audit Log.
     *
     * @param  Request  $request  Objek HTTP Request.
     * @param  TopUp  $topUp  Model TopUp yang membutuhkan persetujuan Direktur.
     */
    public function approveDirektur(Request $request, TopUp $topUp): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi peran Direktur
        if (! $user->isDirektur()) {
            abort(403, 'Akses ditolak: Hanya Direktur yang berwenang memberikan persetujuan tahap ini.');
        }

        // 2. Pemisahan tugas
        if ($topUp->user_id === $user->id) {
            abort(403, 'Akses ditolak: Anda tidak dapat menyetujui pengajuan milik sendiri.');
        }

        // 3. Pastikan status Top-Up masih dalam antrean persetujuan secara atomik
        $txResult = DB::transaction(function () use ($topUp, $user) {
            $lockedTopUp = TopUp::whereKey($topUp->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($lockedTopUp->cash_advance_id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'ACTIVE') {
                return 'CA_NOT_ACTIVE';
            }

            if (! in_array($lockedTopUp->status, ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR'], true)) {
                return 'INVALID_STATUS';
            }

            // 4. Ubah status menjadi APPROVED (disetujui penuh & siap dicairkan)
            $lockedTopUp->update([
                'approved_by_direktur' => $user->id,
                'direktur_approved_at' => now(),
                'status' => 'APPROVED',
            ]);

            return $lockedTopUp;
        });

        if ($txResult === 'CA_NOT_ACTIVE') {
            return back()->with('error', 'Cash Advance induk sudah tidak berstatus ACTIVE.');
        }

        if ($txResult === 'INVALID_STATUS') {
            return back()->with('error', 'Pengajuan Top-Up ini sudah diproses sebelumnya.');
        }

        $topUp = $txResult;

        // 5. Catat persetujuan Direktur ke Audit Log
        AuditLog::record(
            'TOPUP_APPROVED_DIREKTUR',
            $topUp,
            "Top-Up #{$topUp->id} disetujui Direktur ({$user->name}). Status kini APPROVED."
        );

        // 6. Notifikasi ke pemohon bahwa Top-Up telah disetujui Direktur & siap dicairkan
        SystemNotification::send(
            $topUp->user_id,
            'Top-Up Disetujui Direktur',
            'Pengajuan Top-Up Rp '.number_format($topUp->amount, 0, ',', '.')." untuk CA {$topUp->cashAdvance->ca_number} telah disetujui oleh Direktur ({$user->name}) dan siap dicairkan.",
            'success',
            route('cash-advances.show', $topUp->cash_advance_id)
        );

        WhatsAppService::notifyTopUpStage($topUp, 'direktur_approved');

        return back()->with('success', 'Top-Up telah disetujui Direktur dan siap dicairkan.');
    }

    /**
     * Menolak pengajuan Top-Up dengan menyertakan alasan penolakan.
     *
     * Alur kerja:
     * 1. Memeriksa otorisasi (pemohon tidak boleh menolak miliknya sendiri).
     * 2. Memvalidasi kewajiban pengisian alasan penolakan (rejection_reason).
     * 3. Memperbarui status menjadi REJECTED.
     * 4. Merekam ke Audit Log dan menerbitkan notifikasi penolakan kepada pemohon.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat alasan penolakan.
     * @param  TopUp  $topUp  Model TopUp yang ditolak.
     */
    public function reject(Request $request, TopUp $topUp): RedirectResponse
    {
        $user = Auth::user();

        // 1. Pemisahan tugas
        if ($topUp->user_id === $user->id) {
            abort(403, 'Akses ditolak: Anda tidak dapat menolak pengajuan milik sendiri.');
        }

        // 2. Validasi alasan penolakan
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan pengajuan Top-Up wajib diisi.',
        ]);

        // 3. Validasi otorisasi tahap, status belum DISBURSED/REJECTED, & CA ACTIVE secara atomik
        $txResult = DB::transaction(function () use ($topUp, $user, $validated) {
            $lockedTopUp = TopUp::whereKey($topUp->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($lockedTopUp->cash_advance_id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'ACTIVE') {
                return 'CA_NOT_ACTIVE';
            }

            if (! in_array($lockedTopUp->status, ['PENDING_ATASAN', 'PENDING_FINANCE', 'PENDING_DIREKTUR', 'APPROVED'], true)) {
                return 'INVALID_STATUS';
            }

            $canReject = false;
            if ($user->isDirektur()) {
                $canReject = true;
            } elseif ($user->isFinance() && in_array($lockedTopUp->status, ['PENDING_FINANCE', 'APPROVED'], true)) {
                $canReject = true;
            } elseif ($user->isAtasan() && $lockedTopUp->status === 'PENDING_ATASAN' && $lockedTopUp->user->hasManager($user->id)) {
                $canReject = true;
            }

            if (! $canReject) {
                return 'FORBIDDEN';
            }

            $lockedTopUp->update([
                'status' => 'REJECTED',
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $validated['rejection_reason'],
            ]);

            return $lockedTopUp;
        });

        if ($txResult === 'FORBIDDEN') {
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk menolak pengajuan Top-Up ini.');
        }

        if ($txResult === 'CA_NOT_ACTIVE') {
            return back()->with('error', 'Cash Advance induk sudah tidak berstatus ACTIVE.');
        }

        if ($txResult === 'INVALID_STATUS') {
            return back()->with('error', 'Top-Up yang sudah dicairkan atau ditolak tidak dapat ditolak kembali.');
        }

        $topUp = $txResult;

        // 4. Catat penolakan ke Audit Log
        AuditLog::record(
            'TOPUP_REJECTED',
            $topUp,
            "Top-Up #{$topUp->id} ditolak oleh {$user->name}. Alasan: {$validated['rejection_reason']}"
        );

        // 5. Kirim notifikasi bahaya/peringatan ke pemohon
        SystemNotification::send(
            $topUp->user_id,
            'Top-Up Ditolak',
            'Pengajuan Top-Up Rp '.number_format($topUp->amount, 0, ',', '.')." ditolak. Alasan: {$validated['rejection_reason']}",
            'danger',
            route('cash-advances.show', $topUp->cash_advance_id)
        );

        WhatsAppService::notifyTopUpStage($topUp, 'rejected', $validated['rejection_reason']);

        return back()->with('info', 'Pengajuan Top-Up telah ditolak.');
    }

    /**
     * Mencatat pencairan dana Top-Up ke rekening kas pemohon.
     *
     * Alur kerja:
     * 1. Memastikan otorisasi peran (hanya Finance atau Direktur).
     * 2. Memastikan status pengajuan sudah berstatus APPROVED.
     * 3. Memvalidasi nomor referensi bukti transfer/voucher bank (disbursement_ref).
     * 4. Memperbarui status Top-Up menjadi DISBURSED.
     * 5. Secara otomatis, kalkulasi saldo aktif pada model CashAdvance akan bertambah.
     * 6. Merekam pencairan ke Audit Log dan mengirimkan notifikasi ke pemohon bahwa saldo bertambah.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat referensi dan catatan transfer.
     * @param  TopUp  $topUp  Model TopUp yang akan dicairkan.
     */
    public function disburse(Request $request, TopUp $topUp): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi peran perbendaharaan (Finance atau Direktur) & SoD pemohon
        if (! $user->isFinance() && ! $user->isDirektur()) {
            abort(403, 'Akses ditolak: Hanya tim Finance atau Direktur yang dapat mencatat pencairan Top-Up.');
        }

        if ($topUp->user_id === $user->id) {
            abort(403, 'Akses ditolak: Anda tidak dapat mencairkan pengajuan Top-Up milik sendiri.');
        }

        // 2. Validasi nomor referensi transfer bank
        $validated = $request->validate([
            'disbursement_ref' => ['required', 'string', 'max:100'],
            'disbursement_notes' => ['nullable', 'string'],
        ], [
            'disbursement_ref.required' => 'Nomor referensi transfer pencairan top-up wajib diisi.',
        ]);

        // 3. Validasi status & simpan pencairan dana secara atomik dengan lockForUpdate
        $txResult = DB::transaction(function () use ($topUp, $user, $validated) {
            $lockedTopUp = TopUp::whereKey($topUp->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($lockedTopUp->cash_advance_id)->lockForUpdate()->firstOrFail();

            if ($lockedTopUp->user_id === $user->id) {
                return 'FORBIDDEN';
            }

            if ($lockedCa->status !== 'ACTIVE') {
                return 'CA_NOT_ACTIVE';
            }

            if ($lockedTopUp->status !== 'APPROVED') {
                return 'INVALID_STATUS';
            }

            $lockedTopUp->update([
                'status' => 'DISBURSED',
                'disbursed_by' => $user->id,
                'disbursed_at' => now(),
                'disbursement_ref' => $validated['disbursement_ref'],
                'disbursement_notes' => $validated['disbursement_notes'] ?? null,
            ]);

            return $lockedTopUp;
        });

        if ($txResult === 'FORBIDDEN') {
            abort(403, 'Akses ditolak: Anda tidak dapat mencairkan pengajuan Top-Up milik sendiri.');
        }

        if ($txResult === 'CA_NOT_ACTIVE') {
            return back()->with('error', 'Pencairan ditolak: Cash Advance induk tidak berstatus ACTIVE.');
        }

        if ($txResult === 'INVALID_STATUS') {
            return back()->with('error', 'Top-Up belum disetujui sepenuhnya atau sudah dicairkan.');
        }

        $topUp = $txResult;

        // 5. Catat aktivitas pencairan dana ke Audit Log
        AuditLog::record(
            'TOPUP_DISBURSED',
            $topUp,
            'Dana Top-Up Rp '.number_format($topUp->amount, 0, ',', '.')." dicatat cair (Ref: {$validated['disbursement_ref']}). Saldo CA bertambah otomatis."
        );

        // 6. Terbitkan notifikasi ke pemohon bahwa dana telah masuk dan siap dipakai
        SystemNotification::send(
            $topUp->user_id,
            'Dana Top-Up Telah Cair',
            'Top-Up Rp '.number_format($topUp->amount, 0, ',', '.')." telah cair dan ditambahkan ke saldo aktif CA {$topUp->cashAdvance->ca_number}.",
            'success',
            route('cash-advances.show', $topUp->cash_advance_id)
        );

        WhatsAppService::notifyTopUpStage($topUp, 'disbursed');

        return back()->with('success', 'Pencairan Top-Up berhasil dicatat. Saldo CA telah bertambah sebesar Rp '.number_format($topUp->amount, 0, ',', '.').'.');
    }

    /**
     * Menghapus pengajuan Top-Up secara lunak (Soft Delete).
     */
    public function destroy(Request $request, TopUp $topUp): RedirectResponse
    {
        $user = Auth::user();

        if (! $topUp->canBeSoftDeletedBy($user)) {
            abort(403, 'Akses ditolak: Anda tidak berhak menghapus pengajuan Top-Up ini.');
        }

        $validated = $request->validate([
            'delete_reason' => ['required', 'string', 'max:500'],
        ], [
            'delete_reason.required' => 'Alasan penghapusan Top-Up wajib diisi.',
        ]);

        $txResult = DB::transaction(function () use ($topUp, $user, $validated) {
            $lockedTopUp = TopUp::whereKey($topUp->id)->lockForUpdate()->firstOrFail();
            CashAdvance::whereKey($lockedTopUp->cash_advance_id)->lockForUpdate()->firstOrFail();

            if (! $lockedTopUp->canBeSoftDeletedBy($user)) {
                return null;
            }

            $oldValues = $lockedTopUp->toArray();

            $lockedTopUp->update([
                'deleted_by' => $user->id,
                'delete_reason' => $validated['delete_reason'],
            ]);
            $lockedTopUp->delete();

            return [$lockedTopUp, $oldValues];
        });

        if ($txResult === null) {
            return back()->with('error', 'Top-Up tidak dapat dihapus karena statusnya telah berubah.');
        }

        [$topUp, $oldValues] = $txResult;

        AuditLog::record(
            'TOPUP_SOFT_DELETED',
            $topUp,
            "Pengajuan Top-Up #{$topUp->id} sebesar Rp ".number_format($topUp->amount, 0, ',', '.')." dihapus (soft delete) oleh {$user->name}. Alasan: {$validated['delete_reason']}",
            $oldValues,
            [
                'deleted_at' => $topUp->deleted_at?->toDateTimeString(),
                'deleted_by' => $user->id,
                'delete_reason' => $validated['delete_reason'],
            ]
        );

        return redirect()->route('cash-advances.show', $topUp->cash_advance_id)
            ->with('success', 'Pengajuan Top-Up berhasil dihapus.');
    }
}
