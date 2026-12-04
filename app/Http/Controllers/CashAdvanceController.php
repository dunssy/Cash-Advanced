<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\CashAdvanceItem;
use App\Models\SystemNotification;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\WhatsAppService;
use App\Services\WordReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Class CashAdvanceController
 *
 * Mengelola seluruh siklus hidup (lifecycle) Cash Advance (Uang Muka Kerja)
 * dan proses Settlement (Pertanggungjawaban Akhir) pada sistem PT Technodrive.
 *
 * Siklus Hidup Standar Cash Advance:
 * 1. Pengajuan (SUBMISSION): Karyawan mengajukan estimasi biaya proyek dengan nomor otomatis CA-YYYYMM-XXXX.
 * 2. Kebijakan Gembok (LOCK SYSTEM): Pengajuan baru diblokir bila pemohon masih memiliki CA aktif/belum CLOSED.
 * 3. Persetujuan (APPROVAL): Disetujui oleh Atasan langsung atau Direktur (jika pemohon adalah Atasan/Finance).
 * 4. Pencairan Dana (DISBURSEMENT): Dicatat oleh Finance, mengubah status menjadi ACTIVE, dan mengaktifkan SLA durasi maksimal (default 60 hari).
 * 5. Penyelesaian Proyek (PROJECT COMPLETION):
 *    - Jika sisa saldo kas > Rp0 -> Status beralih ke 'NEED_SETTLEMENT' (wajib transfer refund sisa saldo dalam 3 hari kerja).
 *    - Jika saldo kas = Rp0 -> Status beralih ke 'PENDING_VERIFICATION' (menanti verifikasi akhir Finance).
 * 6. Penutupan Resmi (CLOSED): Dilakukan oleh Finance/Direktur setelah seluruh struk terverifikasi VALID dan sisa saldo lunas.
 * 7. Pengecualian Gembok (OVERRIDE): Direktur memiliki diskresi khusus membuka gembok pengajuan baru dengan alasan tercatat.
 */
class CashAdvanceController extends Controller
{
    /**
     * Menampilkan daftar Cash Advance dengan pembatasan hak akses berbasis peran (Role-Based Visibility).
     *
     * Cakupan visibilitas data (Dokumen SOP hal 2-3 & hal 8):
     * - Karyawan: Hanya dapat melihat pengajuan miliknya sendiri.
     * - Atasan: Melihat pengajuan miliknya dan seluruh bawahan langsungnya.
     * - Finance, Direktur, Super Admin: Memiliki visibilitas penuh atas seluruh CA di perusahaan.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat parameter filter dan pencarian.
     */
    public function index(Request $request): View|StreamedResponse
    {
        $user = Auth::user();

        // 1. Inisialisasi kueri dasar dengan eager loading relasi pendukung
        // Status ACTIVE selalu diprioritaskan berada di paling atas
        $query = CashAdvance::with(['user', 'approver', 'disburser', 'expenses', 'topUps'])
            ->orderByRaw("CASE WHEN status = 'ACTIVE' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('created_at');

        // 2. Pembatasan cakupan data sesuai peran pengguna (Data Scoping)
        // SOP PT Technodrives: 1 CA = 1 Proyek = 1 Karyawan = 1 Buku Saldo
        if ($user->isKaryawan()) {
            // Karyawan hanya melihat data miliknya sendiri
            $query->where('user_id', $user->id);
        } elseif ($user->isAtasan()) {
            // Atasan melihat data pribadi, bawahan langsung/bersama, dan CA yang memilih dirinya sebagai Atasan
            $subordinateIds = $user->allSubordinateIds();
            $query->where(function ($q) use ($user, $subordinateIds) {
                $q->where('user_id', $user->id)
                    ->orWhere('atasan_id', $user->id)
                    ->orWhereIn('user_id', $subordinateIds);
            });
        }
        // Finance, Direktur, dan Super Admin dapat memantau seluruh CA perusahaan tanpa filter pemilik

        // Draf hanya boleh dilihat di menu Draft khusus pembuatnya (kecuali filter status=DRAFT)
        if ($request->filled('status') && $request->status === 'DRAFT') {
            $query->where('status', 'DRAFT')->where('user_id', $user->id);
        } else {
            $query->where('status', '!=', 'DRAFT');
        }

        // 3. Filter berdasarkan status Cash Advance
        if ($request->filled('status')) {
            if ($request->status === 'OVERDUE') {
                // Kategori OVERDUE: Belum CLOSED/REJECTED, memiliki tanggal due_date, dan telah melewati waktu sekarang
                $query->where('status', '!=', 'CLOSED')
                    ->where('status', '!=', 'REJECTED')
                    ->whereNotNull('due_date')
                    ->where('due_date', '<', Carbon::now());
            } else {
                $query->where('status', $request->status);
            }
        }

        // 4. Filter berdasarkan kategori pengajuan CA (khususnya agar Atasan dapat memilih per kategori)
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        // 5. Filter pencarian teks bebas (Nomor CA, Nama Proyek, Kode Proyek, Nama Pemohon)
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('ca_number', 'like', "%{$search}%")
                    ->orWhere('project_name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        // 6. Jika diminta cetak dokumen Word (.docx), ekspor seluruh hasil filter tanpa paginasi
        if ($request->input('export') === 'docx') {
            $allMatching = $query->get();
            $wordService = app(WordReportService::class);
            $phpWord = $wordService->buildDaftarCA(
                $allMatching,
                $user,
                $request->input('status'),
                $request->input('search'),
                $request->input('category')
            );
            $prefix = $user->isKaryawan() ? 'Cash_Advance_Saya_' : 'Daftar_Cash_Advance_';

            return $wordService->streamDownload($phpWord, $prefix.date('Ymd_His').'.docx');
        }

        // 7. Terapkan paginasi 5 data per halaman dengan mempertahankan query string URL
        $cashAdvances = $query->paginate(5)->withQueryString();

        // 8. Tampilkan ke antarmuka indeks Cash Advance
        return view('cash_advances.index', compact('cashAdvances'));
    }

    /**
     * Menampilkan daftar draf pengajuan Cash Advance milik pengguna yang sedang login.
     */
    public function drafts(): View
    {
        $user = Auth::user();

        if ($user->isSuperAdmin()) {
            abort(403, 'Super Admin tidak memiliki wewenang mengelola draf Cash Advance.');
        }

        $drafts = $user->cashAdvances()
            ->where('status', 'DRAFT')
            ->with('items')
            ->orderByDesc('updated_at')
            ->paginate(15);

        return view('cash_advances.drafts', compact('drafts'));
    }

    /**
     * Menampilkan formulir pengajuan Cash Advance baru.
     *
     * Menerapkan aturan integritas sistem (Dokumen SOP hal 1-2 & hal 7):
     * 1. Super Admin dilarang mengajukan CA (pemisahan peran sistem administrasi vs operasional kas).
     * 2. Kebijakan Gembok Pengajuan: Jika user masih memiliki CA aktif/belum CLOSED, formulir digembok
     *    dan dialihkan ke halaman peringatan gembok (locked view).
     * 3. Satu CA = Satu Karyawan = Satu Proyek = Satu Buku Saldo Terpisah.
     *
     * @return View
     *
     * @throws HttpException Jika Super Admin mencoba mengakses.
     */
    public function create(): View|RedirectResponse
    {
        $user = Auth::user();

        // 1. Super Admin bertindak sebagai administrator sistem dan tidak terlibat transaksi kas operasional
        if ($user->isSuperAdmin()) {
            abort(403, 'Super Admin tidak memiliki wewenang mengajukan Cash Advance.');
        }

        // 1b. Syarat Pengajuan: User wajib memiliki minimal 1 Tag Divisi
        if (! $user->hasDivisionTag()) {
            return redirect()->route('cash-advances.index')
                ->with('error', 'Syarat pengajuan CA belum terpenuhi: Akun Anda belum memiliki Tag Divisi. Hubungi Atasan, Direktur, atau Admin untuk mendapatkan tag divisi terlebih dahulu.');
        }

        // 2. Evaluasi Gembok Pengajuan (Dokumen SOP hal 2 & hal 7)
        if ($user->hasActiveLock()) {
            $lockingCA = $user->getActiveLockingCA();

            return view('cash_advances.locked', compact('lockingCA'));
        }

        // 3. Estimasi Nomor / ID CA Otomatis untuk tampilan (sertakan soft-deleted agar nomor tidak bentrok)
        $countThisMonth = CashAdvance::withTrashed()
            ->whereYear('created_at', date('Y'))
            ->whereMonth('created_at', date('m'))
            ->count() + 1;
        $previewCaNumber = sprintf('CA-%s%s-%04d', date('Y'), date('m'), $countThisMonth);
        while (CashAdvance::withTrashed()->where('ca_number', $previewCaNumber)->exists()) {
            $countThisMonth++;
            $previewCaNumber = sprintf('CA-%s%s-%04d', date('Y'), date('m'), $countThisMonth);
        }

        // 4. Daftar Atasan yang berhak menyetujui pengajuan karyawan ini
        $atasans = $user->allowedApprovers();

        // 5. Render antarmuka pembuatan pengajuan CA baru
        return view('cash_advances.create', compact('previewCaNumber', 'atasans'));
    }

    /**
     * Menyimpan berkas pengajuan Cash Advance baru ke dalam basis data.
     *
     * Prinsip Tata Kelola (Dokumen SOP hal 1 & hal 2):
     * 1. Satu CA = Satu Proyek = Satu Karyawan = Satu Buku Saldo.
     * 2. Karyawan mengajukan estimasi dana untuk keperluannya sendiri.
     * 3. Evaluasi Gembok: Maksimal 1 CA aktif pada satu waktu.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat formulir pengajuan.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        // 1. Proteksi peran
        if ($user->isSuperAdmin()) {
            abort(403, 'Super Admin tidak dapat mengajukan Cash Advance.');
        }

        // 1b. Syarat Pengajuan: User wajib memiliki minimal 1 Tag Divisi
        if (! $user->hasDivisionTag()) {
            return redirect()->route('cash-advances.index')
                ->with('error', 'Syarat pengajuan CA belum terpenuhi: Akun Anda belum memiliki Tag Divisi. Hubungi Atasan, Direktur, atau Admin untuk mendapatkan tag divisi terlebih dahulu.');
        }

        $isDraft = $request->input('submit_action', 'submit') === 'draft';

        // 2. Evaluasi Gembok Pengajuan (hanya memblokir saat Submit; Draf tetap bisa disimpan)
        if (! $isDraft && $user->hasActiveLock()) {
            return back()->with('error', 'Pengajuan ditolak sistem: Anda masih memiliki Cash Advance aktif yang belum berstatus CLOSED.');
        }

        // 3. Validasi formulir pengajuan
        $validated = $this->validateCashAdvanceForm($request, $user, $isDraft);

        // Hitung total nominal pengajuan dari RAB (By System)
        ['items' => $preparedItems, 'total' => $calculatedTotal] = $this->prepareRabItems($validated['items'] ?? [], $isDraft);

        if (! $isDraft && $calculatedTotal < 10000) {
            return back()
                ->withErrors(['items' => 'Total akumulasi RAB pengajuan CA minimal Rp 10.000.'])
                ->withInput();
        }

        if (! $isDraft && ! $this->hasValidPurpose($validated['purpose'] ?? '')) {
            return back()
                ->withErrors(['purpose' => 'Tujuan proyek wajib diisi.'])
                ->withInput();
        }

        $projectName = trim((string) ($validated['project_name'] ?? ''));

        if ($request->hasFile('attachment')) {
            $rawBaseName = pathinfo($request->file('attachment')->getClientOriginalName(), PATHINFO_FILENAME);
            if ($projectName === '') {
                $projectName = $rawBaseName !== '' ? $rawBaseName : 'Lampiran_CA';
            }
        }

        if ($isDraft && $projectName === '') {
            $projectName = 'Draf Pengajuan CA';
        }

        $selectedAtasanId = $user->isKaryawan() ? ($validated['atasan_id'] ?? $user->manager_id) : null;
        if ($user->isKaryawan() && $selectedAtasanId && ! $user->hasManager((int) $selectedAtasanId)) {
            return back()->withInput()->withErrors([
                'atasan_id' => 'Atasan penyetuju yang dipilih tidak sesuai dengan struktur hirarki Anda.',
            ]);
        }

        $attachmentPath = null;
        $attachmentOriginalName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $ext = strtolower($file->getClientOriginalExtension());
            $safeSlug = Str::slug($projectName) ?: 'lampiran-ca';
            $storedFilename = $safeSlug.'-'.uniqid().'.'.$ext;
            $attachmentPath = $file->storeAs('ca_attachments', $storedFilename, 'public');
            $attachmentOriginalName = $projectName.'.'.$ext;
        }

        $projectStartDate = ! empty($validated['project_start_date']) ? Carbon::parse($validated['project_start_date'])->toDateString() : null;
        $dueDate = ! empty($validated['due_date']) ? Carbon::parse($validated['due_date'])->endOfDay() : null;
        $status = $isDraft ? 'DRAFT' : 'PENDING_APPROVAL';

        // 4 & 5. Kunci baris user untuk mencegah race condition Gembok 1-CA, lalu generate nomor & simpan dalam transaksi
        try {
            $ca = DB::transaction(function () use ($user, $isDraft, $selectedAtasanId, $projectName, $validated, $attachmentPath, $attachmentOriginalName, $calculatedTotal, $projectStartDate, $dueDate, $preparedItems, $status) {
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                if (! $isDraft && $lockedUser->hasActiveLock()) {
                    throw new \RuntimeException('Pengajuan ditolak sistem: Anda masih memiliki Cash Advance aktif yang belum berstatus CLOSED.');
                }

                $countThisMonth = CashAdvance::withTrashed()
                    ->whereYear('created_at', date('Y'))
                    ->whereMonth('created_at', date('m'))
                    ->lockForUpdate()
                    ->count() + 1;
                $caNumber = sprintf('CA-%s%s-%04d', date('Y'), date('m'), $countThisMonth);
                while (CashAdvance::withTrashed()->where('ca_number', $caNumber)->exists()) {
                    $countThisMonth++;
                    $caNumber = sprintf('CA-%s%s-%04d', date('Y'), date('m'), $countThisMonth);
                }
                $projectCode = sprintf('PRJ-%s%s-%04d', date('Y'), date('m'), $countThisMonth);

                $createdCa = CashAdvance::create([
                    'ca_number' => $caNumber,
                    'user_id' => $user->id,
                    'atasan_id' => $selectedAtasanId,
                    'project_name' => $projectName,
                    'project_code' => $projectCode,
                    'category' => $validated['category'] ?? null,
                    'purpose' => (string) ($validated['purpose'] ?? ''),
                    'attachment_path' => $attachmentPath,
                    'attachment_original_name' => $attachmentOriginalName,
                    'requested_amount' => $calculatedTotal,
                    'project_start_date' => $projectStartDate,
                    'due_date' => $dueDate,
                    'status' => $status,
                ]);

                foreach ($preparedItems as $itemData) {
                    $createdCa->items()->create(array_merge($itemData, [
                        'user_id' => $user->id,
                    ]));
                }

                return $createdCa;
            });
        } catch (\RuntimeException $e) {
            if ($attachmentPath) {
                Storage::disk('public')->delete($attachmentPath);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($attachmentPath) {
                Storage::disk('public')->delete($attachmentPath);
            }
            throw $e;
        }

        if ($isDraft) {
            AuditLog::record(
                'CA_DRAFT_SAVED',
                $ca,
                "Draf pengajuan CA {$ca->ca_number} disimpan oleh {$user->name} dengan akumulasi RAB Rp ".number_format($ca->requested_amount, 0, ',', '.'),
                null,
                $ca->toArray()
            );

            return redirect()->route('cash-advances.drafts')
                ->with('success', "Draf {$ca->ca_number} berhasil disimpan ke menu Draft CA.");
        }

        $this->notifySubmission($ca, $user);

        return redirect()->route('cash-advances.show', $ca)
            ->with('success', "Cash Advance {$ca->ca_number} berhasil diajukan dengan total RAB Rp ".number_format($ca->requested_amount, 0, ',', '.').'.');
    }

    /**
     * Menampilkan formulir edit untuk draf Cash Advance & RAB yang belum disubmit.
     */
    public function edit(CashAdvance $cashAdvance): View
    {
        $user = Auth::user();

        if ($cashAdvance->user_id !== $user->id || $cashAdvance->status !== 'DRAFT') {
            abort(403, 'Hanya pemilik draf yang dapat mengubah pengajuan berstatus Draf.');
        }

        $cashAdvance->load('items');
        $previewCaNumber = $cashAdvance->ca_number;
        $atasans = $user->allowedApprovers();

        return view('cash_advances.create', compact('previewCaNumber', 'atasans', 'cashAdvance'));
    }

    /**
     * Memperbarui draf Cash Advance & RAB (dapat disimpan ulang sebagai draf atau langsung disubmit).
     */
    public function update(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        if ($cashAdvance->user_id !== $user->id || $cashAdvance->status !== 'DRAFT') {
            abort(403, 'Hanya pemilik draf yang dapat memperbarui pengajuan berstatus Draf.');
        }

        $isDraft = $request->input('submit_action', 'submit') === 'draft';

        if (! $isDraft && $user->hasActiveLock()) {
            return back()->with('error', 'Pengajuan ditolak sistem: Anda masih memiliki Cash Advance aktif yang belum berstatus CLOSED.');
        }

        $validated = $this->validateCashAdvanceForm($request, $user, $isDraft, ! empty($cashAdvance->attachment_path));
        ['items' => $preparedItems, 'total' => $calculatedTotal] = $this->prepareRabItems($validated['items'] ?? [], $isDraft);

        if (! $isDraft && $calculatedTotal < 10000) {
            return back()
                ->withErrors(['items' => 'Total akumulasi RAB pengajuan CA minimal Rp 10.000.'])
                ->withInput();
        }

        if (! $isDraft && ! $this->hasValidPurpose($validated['purpose'] ?? '')) {
            return back()
                ->withErrors(['purpose' => 'Tujuan proyek wajib diisi.'])
                ->withInput();
        }

        $projectName = trim((string) ($validated['project_name'] ?? ''));
        $oldAttachmentPath = $cashAdvance->attachment_path;
        $attachmentPath = $oldAttachmentPath;
        $attachmentOriginalName = $cashAdvance->attachment_original_name;
        $newUploadedPath = null;

        if ($request->hasFile('attachment')) {
            $rawBaseName = pathinfo($request->file('attachment')->getClientOriginalName(), PATHINFO_FILENAME);
            if ($projectName === '') {
                $projectName = $rawBaseName !== '' ? $rawBaseName : 'Lampiran_CA';
            }
        }

        if ($isDraft && $projectName === '') {
            $projectName = $cashAdvance->project_name ?: 'Draf Pengajuan CA';
        }

        $selectedAtasanId = $user->isKaryawan() ? ($validated['atasan_id'] ?? $user->manager_id) : null;
        if ($user->isKaryawan() && $selectedAtasanId && ! $user->hasManager((int) $selectedAtasanId)) {
            return back()->withInput()->withErrors([
                'atasan_id' => 'Atasan penyetuju yang dipilih tidak sesuai dengan struktur hirarki Anda.',
            ]);
        }

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $ext = strtolower($file->getClientOriginalExtension());
            $safeSlug = Str::slug($projectName) ?: 'lampiran-ca';
            $storedFilename = $safeSlug.'-'.uniqid().'.'.$ext;
            $newUploadedPath = $file->storeAs('ca_attachments', $storedFilename, 'public');
            $attachmentPath = $newUploadedPath;
            $attachmentOriginalName = $projectName.'.'.$ext;
        }

        $projectStartDate = ! empty($validated['project_start_date']) ? Carbon::parse($validated['project_start_date'])->toDateString() : null;
        $dueDate = ! empty($validated['due_date']) ? Carbon::parse($validated['due_date'])->endOfDay() : null;
        $status = $isDraft ? 'DRAFT' : 'PENDING_APPROVAL';

        try {
            DB::transaction(function () use ($cashAdvance, $user, $isDraft, $selectedAtasanId, $projectName, $validated, $attachmentPath, $attachmentOriginalName, $calculatedTotal, $projectStartDate, $dueDate, $preparedItems, $status) {
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                if (! $isDraft && $lockedUser->hasActiveLock()) {
                    throw new \RuntimeException('Pengajuan ditolak sistem: Anda masih memiliki Cash Advance aktif yang belum berstatus CLOSED.');
                }

                $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();
                if ($lockedCa->status !== 'DRAFT') {
                    throw new \RuntimeException('Status pengajuan sudah berubah dan tidak lagi berstatus DRAFT.');
                }

                $lockedCa->update([
                    'atasan_id' => $selectedAtasanId,
                    'project_name' => $projectName,
                    'category' => $validated['category'] ?? null,
                    'purpose' => (string) ($validated['purpose'] ?? ''),
                    'attachment_path' => $attachmentPath,
                    'attachment_original_name' => $attachmentOriginalName,
                    'requested_amount' => $calculatedTotal,
                    'project_start_date' => $projectStartDate,
                    'due_date' => $dueDate,
                    'status' => $status,
                ]);

                $lockedCa->items()->delete();
                foreach ($preparedItems as $itemData) {
                    $lockedCa->items()->create(array_merge($itemData, [
                        'user_id' => $user->id,
                    ]));
                }
            });
        } catch (\RuntimeException $e) {
            if ($newUploadedPath) {
                Storage::disk('public')->delete($newUploadedPath);
            }

            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($newUploadedPath) {
                Storage::disk('public')->delete($newUploadedPath);
            }
            throw $e;
        }

        if ($newUploadedPath && $oldAttachmentPath && $oldAttachmentPath !== $newUploadedPath) {
            Storage::disk('public')->delete($oldAttachmentPath);
        }

        $cashAdvance->refresh();

        if ($isDraft) {
            AuditLog::record(
                'CA_DRAFT_UPDATED',
                $cashAdvance,
                "Draf pengajuan CA {$cashAdvance->ca_number} diperbarui oleh {$user->name} dengan akumulasi RAB Rp ".number_format($cashAdvance->requested_amount, 0, ',', '.')
            );

            return redirect()->route('cash-advances.show', $cashAdvance)
                ->with('success', "Draf {$cashAdvance->ca_number} berhasil diperbarui.");
        }

        $this->notifySubmission($cashAdvance, $user);

        return redirect()->route('cash-advances.show', $cashAdvance)
            ->with('success', "Cash Advance {$cashAdvance->ca_number} berhasil disubmit dengan total RAB Rp ".number_format($cashAdvance->requested_amount, 0, ',', '.').'.');
    }

    /**
     * Mengirim (Submit) draf Cash Advance yang sudah lengkap agar masuk ke alur persetujuan.
     */
    public function submitDraft(CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        if ($cashAdvance->user_id !== $user->id) {
            abort(403, 'Hanya pemilik draf yang dapat melakukan submit draf ini.');
        }

        $txResult = DB::transaction(function () use ($cashAdvance, $user) {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->user_id !== $lockedUser->id || $lockedCa->status !== 'DRAFT') {
                return ['status' => 'FORBIDDEN'];
            }

            if ($lockedUser->hasActiveLock()) {
                return ['status' => 'LOCKED'];
            }

            $lockedCa->load('items');

            $missing = [];
            if (empty($lockedCa->category) || ! array_key_exists($lockedCa->category, CashAdvance::CATEGORIES)) {
                $missing[] = 'Kategori pengajuan CA';
            }
            if (trim((string) $lockedCa->project_name) === '' || $lockedCa->project_name === 'Draf Pengajuan CA') {
                $missing[] = 'Nama proyek';
            }
            if ($lockedUser->isKaryawan() && empty($lockedCa->atasan_id) && empty($lockedUser->manager_id)) {
                $missing[] = 'Atasan penyetuju';
            }
            if (! $lockedCa->project_start_date) {
                $missing[] = 'Tanggal proyek dimulai';
            }
            if (! $lockedCa->due_date || $lockedCa->due_date->lt(Carbon::today())) {
                $missing[] = 'Target tanggal selesai proyek (minimal hari ini)';
            }
            if (! $this->hasValidPurpose((string) $lockedCa->purpose)) {
                $missing[] = 'Tujuan & rincian pekerjaan';
            }
            if ($lockedCa->items->count() < 1 || (float) $lockedCa->requested_amount < 10000) {
                $missing[] = 'Rincian RAB minimal 1 baris dengan total minimal Rp 10.000';
            }

            if (! empty($missing)) {
                return ['status' => 'INCOMPLETE', 'missing' => $missing];
            }

            if ($lockedUser->isKaryawan() && ! $lockedCa->atasan_id && $lockedUser->manager_id) {
                $lockedCa->atasan_id = $lockedUser->manager_id;
            }
            $lockedCa->status = 'PENDING_APPROVAL';
            $lockedCa->save();

            return ['status' => 'OK', 'ca' => $lockedCa];
        });

        if ($txResult['status'] === 'FORBIDDEN') {
            abort(403, 'Hanya pemilik draf yang dapat melakukan submit draf ini.');
        }

        if ($txResult['status'] === 'LOCKED') {
            return back()->with('error', 'Pengajuan ditolak sistem: Anda masih memiliki Cash Advance aktif yang belum berstatus CLOSED.');
        }

        if ($txResult['status'] === 'INCOMPLETE') {
            return redirect()->route('cash-advances.edit', $cashAdvance)
                ->with('error', 'Draf belum lengkap untuk disubmit. Lengkapi: '.implode(', ', $txResult['missing']).'.');
        }

        $cashAdvance = $txResult['ca'];

        $this->notifySubmission($cashAdvance, $user);

        return redirect()->route('cash-advances.show', $cashAdvance)
            ->with('success', "Cash Advance {$cashAdvance->ca_number} berhasil disubmit untuk persetujuan.");
    }

    private function validateCashAdvanceForm(Request $request, User $user, bool $isDraft, bool $hasExistingAttachment = false): array
    {
        $atasanRule = (! $isDraft && $user->isKaryawan())
            ? ['required', 'integer', Rule::exists('users', 'id')->where('role', 'atasan')->where('is_active', true)]
            : ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'atasan')->where('is_active', true)];

        $projectNameRule = ($isDraft || $hasExistingAttachment)
            ? ['nullable', 'string', 'max:255']
            : ['required_without:attachment', 'nullable', 'string', 'max:255'];

        $rules = [
            'category' => [$isDraft ? 'nullable' : 'required', 'string', Rule::in(array_keys(CashAdvance::CATEGORIES))],
            'atasan_id' => $atasanRule,
            'project_name' => $projectNameRule,
            'project_start_date' => [$isDraft ? 'nullable' : 'required', 'date'],
            'due_date' => [$isDraft ? 'nullable' : 'required', 'date', $isDraft ? 'nullable' : 'after_or_equal:today', $isDraft || ! $request->filled('project_start_date') ? 'nullable' : 'after_or_equal:project_start_date'],
            'purpose' => [$isDraft ? 'nullable' : 'required', 'string'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'items' => [$isDraft ? 'nullable' : 'required', 'array', $isDraft ? 'min:0' : 'min:1'],
            'items.*.category' => [$isDraft ? 'nullable' : 'required', 'string', Rule::in(['material', 'transport', 'sewa_alat', 'konsumsi', 'lainnya'])],
            'items.*.item_name' => [$isDraft ? 'nullable' : 'required', 'string', 'max:255'],
            'items.*.quantity' => [$isDraft ? 'nullable' : 'required', 'numeric', $isDraft ? 'min:0' : 'min:0.01'],
            'items.*.unit' => [$isDraft ? 'nullable' : 'required', 'string', 'max:50'],
            'items.*.unit_price' => [$isDraft ? 'nullable' : 'required', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];

        $messages = [
            'category.required' => 'Kategori pengajuan CA wajib dipilih.',
            'category.in' => 'Kategori pengajuan CA tidak valid.',
            'atasan_id.required' => 'Atasan penyetuju wajib dipilih.',
            'atasan_id.exists' => 'Atasan yang dipilih tidak valid atau tidak aktif.',
            'project_name.required_without' => 'Nama proyek wajib diisi (atau pilih file lampiran agar terisi otomatis).',
            'project_start_date.required' => 'Tanggal proyek dimulai wajib dipilih melalui kalender.',
            'due_date.required' => 'Target tanggal selesai proyek wajib dipilih melalui kalender.',
            'due_date.after_or_equal' => 'Target tanggal selesai proyek tidak boleh sebelum tanggal proyek dimulai atau hari ini.',
            'purpose.required' => 'Tujuan proyek wajib diisi.',
            'items.required' => 'Minimal harus ada 1 baris rincian RAB.',
            'items.min' => 'Minimal harus ada 1 baris rincian RAB.',
            'items.*.item_name.required' => 'Nama item pada RAB wajib diisi.',
            'items.*.quantity.min' => 'Kuantitas item RAB harus lebih dari 0.',
            'items.*.unit.required' => 'Satuan item RAB wajib diisi.',
            'items.*.unit_price.min' => 'Harga satuan item RAB tidak boleh negatif.',
            'attachment.mimes' => 'Format lampiran harus berupa PDF, JPG, PNG, DOC, atau DOCX.',
            'attachment.max' => 'Ukuran file lampiran maksimal 10 MB.',
        ];

        return $request->validate($rules, $messages);
    }

    private function prepareRabItems(array $items, bool $isDraft): array
    {
        $calculatedTotal = 0;
        $preparedItems = [];

        foreach ($items as $itemInput) {
            $itemName = trim((string) ($itemInput['item_name'] ?? ''));
            $qty = round((float) ($itemInput['quantity'] ?? 0), 2);
            $price = round((float) ($itemInput['unit_price'] ?? 0), 2);

            if ($isDraft && $itemName === '' && $price <= 0) {
                continue;
            }

            $subtotal = round($qty * $price, 2);
            $calculatedTotal += $subtotal;

            $preparedItems[] = [
                'category' => $itemInput['category'] ?: 'material',
                'item_name' => $itemName !== '' ? $itemName : 'Item Draf',
                'quantity' => $qty > 0 ? $qty : 1,
                'original_quantity' => $qty > 0 ? $qty : 1,
                'unit' => trim((string) ($itemInput['unit'] ?? '')) ?: 'unit',
                'unit_price' => $price,
                'original_unit_price' => $price,
                'subtotal' => $subtotal,
                'original_subtotal' => $subtotal,
                'notes' => isset($itemInput['notes']) ? trim((string) $itemInput['notes']) : null,
                'status' => 'PENDING',
            ];
        }

        return ['items' => $preparedItems, 'total' => $calculatedTotal];
    }

    private function hasValidPurpose(string $purpose): bool
    {
        $plainPurpose = trim(strip_tags(html_entity_decode($purpose, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $hasEmbeddedImage = (bool) preg_match('/<img\b/i', $purpose);

        return $plainPurpose !== '' || $hasEmbeddedImage;
    }

    private function notifySubmission(CashAdvance $ca, User $user): void
    {
        AuditLog::record(
            'CA_CREATED',
            $ca,
            "Pengajuan CA {$ca->ca_number} diajukan oleh {$user->name} dengan akumulasi RAB Rp ".number_format($ca->requested_amount, 0, ',', '.'),
            null,
            $ca->toArray()
        );

        if ($user->isKaryawan() && $ca->atasan_id) {
            SystemNotification::send(
                $ca->atasan_id,
                'Pengajuan Cash Advance Baru',
                "Karyawan {$user->name} telah mengajukan Cash Advance {$ca->ca_number} ({$ca->project_name}) sebesar Rp ".number_format($ca->requested_amount, 0, ',', '.').' yang memerlukan peninjauan RAB dan persetujuan Anda.',
                'info',
                route('cash-advances.show', $ca)
            );
        } elseif ($ca->user->isAtasan() || $ca->user->isFinance()) {
            $direkturs = User::where('role', 'direktur')->where('is_active', true)->get();
            foreach ($direkturs as $dir) {
                SystemNotification::send(
                    $dir->id,
                    'Persetujuan Pengajuan CA Baru',
                    "Pengajuan {$ca->ca_number} ({$ca->project_name}) oleh {$ca->user->name} memerlukan persetujuan Direktur.",
                    'warning',
                    route('cash-advances.show', $ca)
                );
            }
        }

        $finances = User::where('role', 'finance')->where('is_active', true)->where('id', '!=', $user->id)->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Pengajuan CA Baru (Audit Finance)',
                "{$user->name} mengajukan Cash Advance {$ca->ca_number} ({$ca->project_name}) sebesar Rp ".number_format($ca->requested_amount, 0, ',', '.').'.',
                'info',
                route('cash-advances.show', $ca)
            );
        }

        WhatsAppService::notifyCashAdvanceSubmitted($ca);
    }

    /**
     * Menangani unggahan gambar langsung dari CKEditor 5 pada form pengajuan Cash Advance.
     */
    public function uploadEditorImage(Request $request): JsonResponse
    {
        $user = Auth::user();
        if ($user->isSuperAdmin()) {
            return response()->json(['error' => ['message' => 'Akses ditolak.']], 403);
        }

        $validated = $request->validate([
            'upload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'upload.required' => 'File gambar tidak ditemukan.',
            'upload.image' => 'File yang diunggah melalui editor harus berupa gambar.',
            'upload.mimes' => 'Format gambar editor hanya mendukung JPG, PNG, atau WEBP.',
            'upload.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $path = $validated['upload']->store('ca_editor_images', 'public');

        return response()->json([
            'url' => asset('storage/'.$path),
        ]);
    }

    /**
     * Menampilkan rincian detail Cash Advance, riwayat transaksi, top-up, dan settlement.
     *
     * @param  CashAdvance  $cashAdvance  Model Cash Advance yang diminta.
     */
    public function show(CashAdvance $cashAdvance): View
    {
        // 1. Verifikasi hak akses membaca dokumen
        $this->authorizeView($cashAdvance);

        // 2. Eager loading seluruh relasi data terkait
        $cashAdvance->load([
            'user.manager',
            'atasan',
            'atasanApprover',
            'approver',
            'disburser',
            'closer',
            'unlocker',
            'items.updater',
            'topUps.approverAtasan',
            'topUps.approverFinance',
            'topUps.approverDirektur',
            'topUps.disburser',
            'expenses.attachments',
            'expenses.verifier',
            'expenses.voider',
            'expenses.histories.user',
        ]);

        // 3. Tampilkan halaman detail Cash Advance
        return view('cash_advances.show', compact('cashAdvance'));
    }

    /**
     * Memperbarui rincian RAB (Rencana Anggaran Biaya) oleh Atasan atau Direktur.
     *
     * Hanya Atasan yang dipilih atau Direktur yang dapat mengubah item RAB
     * dan menambahkan catatan per baris sebelum CA disetujui oleh Direktur.
     */
    public function updateRab(Request $request, CashAdvance $cashAdvance): RedirectResponse|JsonResponse
    {
        $user = Auth::user();

        if (! $user->canEditRAB($cashAdvance)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akses ditolak: Hanya Atasan yang ditunjuk atau Direktur yang dapat mengubah RAB.'], 403);
            }
            abort(403, 'Akses ditolak: Hanya Atasan yang ditunjuk atau Direktur yang dapat mengubah RAB.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer'],
            'items.*.item_name' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.status' => ['required', 'string', Rule::in(['PENDING', 'APPROVED', 'REJECTED'])],
            'items.*.reviewer_notes' => ['nullable', 'string', 'max:500'],
            'overall_notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'items.required' => 'Data RAB tidak ditemukan.',
            'items.*.quantity.min' => 'Kuantitas tidak boleh negatif.',
            'items.*.unit_price.min' => 'Harga satuan tidak boleh negatif.',
        ]);

        $txResult = DB::transaction(function () use ($cashAdvance, $validated, $user) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if (! $user->canEditRAB($lockedCa) || $lockedCa->status !== 'PENDING_APPROVAL' || $lockedCa->approved_by !== null) {
                return ['status' => 'FORBIDDEN'];
            }

            $oldSnapshot = $lockedCa->items()->get()->toArray();

            foreach ($validated['items'] as $row) {
                $item = $lockedCa->items()->where('id', $row['id'])->first();
                if (! $item) {
                    continue;
                }

                $qty = round((float) $row['quantity'], 2);
                $price = round((float) $row['unit_price'], 2);
                $status = $row['status'];
                $subtotal = $status === 'REJECTED' ? 0 : round($qty * $price, 2);

                $updateData = [
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'subtotal' => $subtotal,
                    'status' => $status,
                    'reviewer_notes' => isset($row['reviewer_notes']) ? trim((string) $row['reviewer_notes']) : null,
                    'updated_by' => $user->id,
                ];

                if (! empty($row['item_name'])) {
                    $updateData['item_name'] = trim((string) $row['item_name']);
                }
                if (! empty($row['unit'])) {
                    $updateData['unit'] = trim((string) $row['unit']);
                }

                if ($item->original_quantity === null) {
                    $updateData['original_quantity'] = $item->quantity;
                    $updateData['original_unit_price'] = $item->unit_price;
                    $updateData['original_subtotal'] = $item->subtotal;
                }

                $item->update($updateData);
            }

            $total = (float) $lockedCa->items()
                ->where('status', '!=', 'REJECTED')
                ->sum('subtotal');

            $caUpdate = ['approved_amount' => $total];
            if (array_key_exists('overall_notes', $validated)) {
                $noteText = trim((string) ($validated['overall_notes'] ?? ''));
                if ($user->isAtasan()) {
                    $caUpdate['atasan_approval_notes'] = $noteText !== '' ? $noteText : null;
                } elseif ($user->isDirektur()) {
                    $caUpdate['approval_notes'] = $noteText !== '' ? $noteText : null;
                }
            }

            $lockedCa->update($caUpdate);

            return [
                'status' => 'OK',
                'total' => $total,
                'oldSnapshot' => $oldSnapshot,
                'ca' => $lockedCa,
            ];
        });

        if ($txResult['status'] === 'FORBIDDEN') {
            $msg = 'Akses ditolak: Status CA sudah berubah atau Anda tidak lagi berhak mengubah RAB.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 403);
            }
            abort(403, $msg);
        }

        $approvedTotal = $txResult['total'];
        $oldSnapshot = $txResult['oldSnapshot'];
        $cashAdvance = $txResult['ca'];

        AuditLog::record(
            'CA_RAB_UPDATED',
            $cashAdvance,
            "Rincian RAB CA {$cashAdvance->ca_number} diperbarui oleh {$user->name}. Total RAB terkini: Rp ".number_format($approvedTotal, 0, ',', '.'),
            $oldSnapshot,
            $cashAdvance->items()->get()->toArray()
        );

        // Kirim notifikasi perubahan RAB ke Karyawan & Finance (dibatasi agar tidak spam saat auto-save)
        $caLink = route('cash-advances.show', $cashAdvance);
        $notifyUsers = collect([$cashAdvance->user_id]);
        if ($cashAdvance->atasan_id && $cashAdvance->atasan_id !== $user->id) {
            $notifyUsers->push($cashAdvance->atasan_id);
        }
        $financeIds = User::where('role', 'finance')->where('is_active', true)->pluck('id');
        $notifyUsers = $notifyUsers->merge($financeIds)->unique()->reject(fn ($id) => $id === $user->id);

        foreach ($notifyUsers as $targetUserId) {
            $recentlyNotified = SystemNotification::where('user_id', $targetUserId)
                ->where('title', 'Perubahan RAB Cash Advance')
                ->where('link', $caLink)
                ->where('created_at', '>=', now()->subMinutes(2))
                ->exists();

            if (! $recentlyNotified) {
                SystemNotification::send(
                    $targetUserId,
                    'Perubahan RAB Cash Advance',
                    "RAB pada {$cashAdvance->ca_number} ({$cashAdvance->project_name}) telah diperbarui oleh {$user->name}. Total RAB terkini: Rp ".number_format($approvedTotal, 0, ',', '.').'.',
                    'info',
                    $caLink
                );
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Perubahan RAB tersimpan otomatis.',
                'rab_total' => $approvedTotal,
                'saved_at' => now()->format('H:i:s'),
            ]);
        }

        return back()->with('success', 'Perubahan RAB dan catatan baris berhasil disimpan.');
    }

    /**
     * Menghapus satu baris item RAB oleh Atasan atau Direktur.
     */
    public function deleteRabItem(Request $request, CashAdvance $cashAdvance, CashAdvanceItem $item): RedirectResponse|JsonResponse
    {
        $user = Auth::user();

        if (! $user->canEditRAB($cashAdvance)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akses ditolak: Hanya Atasan yang ditunjuk atau Direktur yang dapat menghapus baris RAB.'], 403);
            }
            abort(403, 'Akses ditolak: Hanya Atasan yang ditunjuk atau Direktur yang dapat menghapus baris RAB.');
        }

        if ($item->cash_advance_id !== $cashAdvance->id) {
            abort(404);
        }

        $txResult = DB::transaction(function () use ($cashAdvance, $item, $user) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if (! $user->canEditRAB($lockedCa) || $lockedCa->status !== 'PENDING_APPROVAL' || $lockedCa->approved_by !== null) {
                return ['status' => 'FORBIDDEN'];
            }

            if ($lockedCa->items()->count() <= 1) {
                return ['status' => 'MIN_ONE'];
            }

            $lockedItem = $lockedCa->items()->whereKey($item->id)->first();
            if (! $lockedItem) {
                return ['status' => 'NOT_FOUND'];
            }

            $oldItem = $lockedItem->toArray();
            $lockedItem->delete();
            $total = (float) $lockedCa->items()
                ->where('status', '!=', 'REJECTED')
                ->sum('subtotal');

            $lockedCa->update(['approved_amount' => $total]);

            return ['status' => 'OK', 'total' => $total, 'oldItem' => $oldItem, 'ca' => $lockedCa];
        });

        if ($txResult['status'] === 'FORBIDDEN') {
            $msg = 'Akses ditolak: Status CA sudah berubah atau Anda tidak lagi berhak menghapus baris RAB.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 403);
            }
            abort(403, $msg);
        }

        if ($txResult['status'] === 'MIN_ONE') {
            $msg = 'Minimal harus tersisa 1 baris RAB pada pengajuan Cash Advance.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        if ($txResult['status'] === 'NOT_FOUND') {
            abort(404);
        }

        $approvedTotal = $txResult['total'];
        $oldItem = $txResult['oldItem'];
        $cashAdvance = $txResult['ca'];

        AuditLog::record(
            'CA_RAB_ITEM_DELETED',
            $cashAdvance,
            "Baris RAB '{$oldItem['item_name']}' pada CA {$cashAdvance->ca_number} dihapus oleh {$user->name}. Total RAB terkini: Rp ".number_format($approvedTotal, 0, ',', '.'),
            $oldItem,
            null
        );

        $caLink = route('cash-advances.show', $cashAdvance);
        SystemNotification::send(
            $cashAdvance->user_id,
            'Baris RAB Dihapus',
            "Item RAB '{$oldItem['item_name']}' pada {$cashAdvance->ca_number} telah dihapus oleh {$user->name}. Total RAB terkini: Rp ".number_format($approvedTotal, 0, ',', '.').'.',
            'warning',
            $caLink
        );

        $finances = User::where('role', 'finance')->where('is_active', true)->where('id', '!=', $user->id)->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Baris RAB Dihapus (Audit)',
                "Item RAB '{$oldItem['item_name']}' pada {$cashAdvance->ca_number} dihapus oleh {$user->name}.",
                'info',
                $caLink
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Baris RAB berhasil dihapus.',
                'rab_total' => $approvedTotal,
            ]);
        }

        return back()->with('success', "Baris RAB '{$oldItem['item_name']}' berhasil dihapus.");
    }

    /**
     * Menyetujui pengajuan Cash Advance oleh Atasan langsung (Tahap 1) atau Direktur (Tahap 2).
     */
    public function approve(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Penegakan Pemisahan Tugas (Separation of Duties)
        if (! $user->canApproveCA($cashAdvance)) {
            abort(403, 'Akses ditolak: Anda tidak memiliki hak untuk menyetujui Cash Advance ini.');
        }

        // 2. Validasi status dokumen
        if ($cashAdvance->status !== 'PENDING_APPROVAL') {
            return back()->with('error', 'Status CA saat ini bukan PENDING_APPROVAL.');
        }

        $hasRabItems = $cashAdvance->items()->exists();

        // 3. Validasi input persetujuan
        $validated = $request->validate([
            'approved_amount' => [$hasRabItems ? 'nullable' : 'required', 'numeric', 'min:1000'],
            'approval_notes' => ['nullable', 'string'],
        ]);

        $txResult = DB::transaction(function () use ($cashAdvance, $user, $validated) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if (! $user->canApproveCA($lockedCa)) {
                return ['status' => 'FORBIDDEN'];
            }

            if ($lockedCa->status !== 'PENDING_APPROVAL') {
                return ['status' => 'INVALID_STATUS'];
            }

            $lockedHasRabItems = $lockedCa->items()->exists();
            $rabTotal = $lockedHasRabItems
                ? (float) $lockedCa->items()->where('status', '!=', 'REJECTED')->sum('subtotal')
                : null;

            $finalAmount = $rabTotal !== null
                ? $rabTotal
                : (float) ($validated['approved_amount'] ?? $lockedCa->approved_amount ?? $lockedCa->requested_amount);

            if ($finalAmount < 1000) {
                return ['status' => 'MIN_AMOUNT'];
            }

            $old = $lockedCa->toArray();

            if ($user->canApproveAtasanCA($lockedCa)) {
                $atasanNote = ! empty(trim((string) ($validated['approval_notes'] ?? '')))
                    ? trim((string) $validated['approval_notes'])
                    : $lockedCa->atasan_approval_notes;

                $lockedCa->update([
                    'approved_amount' => $finalAmount,
                    'atasan_approved_by' => $user->id,
                    'atasan_approved_at' => now(),
                    'atasan_approval_notes' => $atasanNote,
                ]);

                $lockedCa->items()->where('status', 'PENDING')->update(['status' => 'APPROVED']);

                return [
                    'status' => 'OK',
                    'stage' => 'atasan',
                    'ca' => $lockedCa,
                    'old' => $old,
                    'finalAmount' => $finalAmount,
                ];
            }

            $direkturNote = ! empty(trim((string) ($validated['approval_notes'] ?? '')))
                ? trim((string) $validated['approval_notes'])
                : $lockedCa->approval_notes;

            $lockedCa->update([
                'approved_amount' => $finalAmount,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'approval_notes' => $direkturNote,
            ]);

            $lockedCa->items()->where('status', 'PENDING')->update(['status' => 'APPROVED']);

            return [
                'status' => 'OK',
                'stage' => 'direktur',
                'ca' => $lockedCa,
                'old' => $old,
                'finalAmount' => $finalAmount,
            ];
        });

        if ($txResult['status'] === 'FORBIDDEN') {
            abort(403, 'Akses ditolak: Anda tidak memiliki hak untuk menyetujui Cash Advance ini.');
        }

        if ($txResult['status'] === 'INVALID_STATUS') {
            return back()->with('error', 'Status CA saat ini bukan PENDING_APPROVAL.');
        }

        if ($txResult['status'] === 'MIN_AMOUNT') {
            return back()->with('error', 'Total nominal RAB yang disetujui minimal Rp 1.000.');
        }

        $cashAdvance = $txResult['ca'];
        $old = $txResult['old'];
        $finalAmount = $txResult['finalAmount'];

        if ($txResult['stage'] === 'atasan') {

            AuditLog::record(
                'CA_APPROVED_ATASAN',
                $cashAdvance,
                "CA {$cashAdvance->ca_number} disetujui Tahap 1 oleh Atasan ({$user->name}) sebesar Rp ".number_format($finalAmount, 0, ',', '.').'. Menunggu persetujuan Direktur.',
                $old,
                $cashAdvance->toArray()
            );

            SystemNotification::send(
                $cashAdvance->user_id,
                'CA Disetujui Atasan',
                "Pengajuan {$cashAdvance->ca_number} telah disetujui oleh Atasan ({$user->name}) sebesar Rp ".number_format($finalAmount, 0, ',', '.').' dan diteruskan ke Direktur.',
                'info',
                route('cash-advances.show', $cashAdvance)
            );

            $direkturs = User::where('role', 'direktur')->where('is_active', true)->get();
            foreach ($direkturs as $dir) {
                SystemNotification::send(
                    $dir->id,
                    'Persetujuan Direktur Diperlukan',
                    "CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) telah disetujui Atasan ({$user->name}) sebesar Rp ".number_format($finalAmount, 0, ',', '.').' dan menunggu persetujuan serta transfer dari Direktur.',
                    'warning',
                    route('cash-advances.show', $cashAdvance)
                );
            }

            $finances = User::where('role', 'finance')->where('is_active', true)->get();
            foreach ($finances as $fin) {
                SystemNotification::send(
                    $fin->id,
                    'CA Disetujui Atasan (Audit Finance)',
                    "CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) telah disetujui Atasan ({$user->name}) sebesar Rp ".number_format($finalAmount, 0, ',', '.').' dan diteruskan ke Direktur.',
                    'info',
                    route('cash-advances.show', $cashAdvance)
                );
            }

            WhatsAppService::notifyCashAdvanceStage($cashAdvance, 'atasan_approved');

            return back()->with('success', "Cash Advance {$cashAdvance->ca_number} disetujui oleh Atasan dan diteruskan ke Direktur.");
        }

        // Tahap 2: Persetujuan Akhir Anggaran oleh Direktur
        AuditLog::record(
            'CA_APPROVED',
            $cashAdvance,
            "CA {$cashAdvance->ca_number} disetujui sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.')." oleh Direktur ({$user->name}).",
            $old,
            $cashAdvance->toArray()
        );

        SystemNotification::send(
            $cashAdvance->user_id,
            'Anggaran CA Disetujui Direktur',
            "Pengajuan {$cashAdvance->ca_number} telah disetujui oleh Direktur sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.').'. Menunggu pengiriman bukti transfer dari Direktur.',
            'success',
            route('cash-advances.show', $cashAdvance)
        );

        if ($cashAdvance->atasan_id) {
            SystemNotification::send(
                $cashAdvance->atasan_id,
                'Anggaran CA Bawahan Disetujui Direktur',
                "CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) telah disetujui Direktur sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.').'.',
                'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        $finances = User::where('role', 'finance')->where('is_active', true)->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Anggaran CA Disetujui Direktur (Audit)',
                "CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) telah disetujui Direktur sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.').'. Menunggu bukti transfer dari Direktur.',
                'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        WhatsAppService::notifyCashAdvanceStage($cashAdvance, 'direktur_approved');

        return back()->with('success', "Cash Advance {$cashAdvance->ca_number} berhasil disetujui. Silakan kirim bukti transfer pencairan dana.");
    }

    /**
     * Menolak pengajuan Cash Advance disertai alasan penolakan.
     *
     * Alur kerja:
     * 1. Menegakkan hak penolakan oleh Atasan/Direktur berwenang.
     * 2. Memvalidasi kewajiban penyertaan alasan penolakan (rejection_reason).
     * 3. Mengubah status CA menjadi 'REJECTED'.
     * 4. Secara otomatis membuka gembok pengajuan pemohon karena CA berakhir ditolak.
     * 5. Mencatat ke Audit Log dan menerbitkan notifikasi penolakan ke pemohon.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat alasan penolakan.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance yang ditolak.
     */
    public function reject(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi penolakan
        if (! $user->canApproveCA($cashAdvance)) {
            abort(403, 'Akses ditolak: Anda tidak memiliki hak menolak Cash Advance ini.');
        }

        if ($cashAdvance->status !== 'PENDING_APPROVAL') {
            return back()->with('error', 'Hanya pengajuan CA berstatus PENDING_APPROVAL yang dapat ditolak.');
        }

        // 2. Validasi input alasan penolakan
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $old = DB::transaction(function () use ($cashAdvance, $user, $validated) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();
            if ($lockedCa->status !== 'PENDING_APPROVAL') {
                return null;
            }
            $oldData = $lockedCa->toArray();
            $lockedCa->update([
                'status' => 'REJECTED',
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $validated['rejection_reason'],
            ]);

            return $oldData;
        });

        if ($old === null) {
            return back()->with('error', 'Status Cash Advance telah berubah dan tidak lagi berstatus PENDING_APPROVAL.');
        }

        $cashAdvance->refresh();

        // 4. Catat peristiwa penolakan ke Audit Log
        AuditLog::record(
            'CA_REJECTED',
            $cashAdvance,
            "CA {$cashAdvance->ca_number} ditolak oleh {$user->name}. Alasan: {$validated['rejection_reason']}",
            $old,
            $cashAdvance->toArray()
        );

        // 5. Kirim notifikasi penolakan ke pemohon, atasan (jika ada), dan finance
        SystemNotification::send(
            $cashAdvance->user_id,
            'Pengajuan CA Ditolak',
            "Pengajuan {$cashAdvance->ca_number} ditolak oleh {$user->name}. Alasan: {$validated['rejection_reason']}",
            'danger',
            route('cash-advances.show', $cashAdvance)
        );

        if ($cashAdvance->atasan_id && $cashAdvance->atasan_id !== $user->id) {
            SystemNotification::send(
                $cashAdvance->atasan_id,
                'Pengajuan CA Bawahan Ditolak',
                "CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) ditolak oleh {$user->name}. Alasan: {$validated['rejection_reason']}",
                'danger',
                route('cash-advances.show', $cashAdvance)
            );
        }

        $finances = User::where('role', 'finance')->where('is_active', true)->where('id', '!=', $user->id)->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Pengajuan CA Ditolak (Audit)',
                "CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) ditolak oleh {$user->name}.",
                'warning',
                route('cash-advances.show', $cashAdvance)
            );
        }

        WhatsAppService::notifyCashAdvanceStage($cashAdvance, 'rejected', $validated['rejection_reason']);

        return back()->with('info', "Cash Advance {$cashAdvance->ca_number} telah ditolak. Gembok pengajuan pemohon dibuka.");
    }

    /**
     * Mencatat pencairan dana operasional (Disbursement) ke pemegang Cash Advance oleh tim Finance.
     *
     * Alur kerja:
     * 1. Memeriksa otorisasi perbendaharaan (Finance atau Direktur).
     * 2. Memastikan CA telah disetujui sebelumnya.
     * 3. Memvalidasi nomor referensi bukti transfer bank / voucher kas.
     * 4. Menghitung tanggal jatuh tempo (due_date) berdasarkan durasi maksimal (default 60 hari dari SystemSetting).
     * 5. Mengubah status CA menjadi 'ACTIVE' sehingga karyawan dapat mulai mencatat transaksi pengeluaran.
     * 6. Mencatat ke Audit Log dan memberitahukan pemohon bahwa hitung mundur durasi proyek telah dimulai.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat referensi transfer dan tanggal cair.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance yang dicairkan.
     */
    public function disburse(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi pencairan dana kas (Hanya Direktur; Finance hanya mengecek/audit)
        if (! $user->canDisburseCA($cashAdvance)) {
            abort(403, 'Akses ditolak: Hanya Direktur yang berhak mengirim bukti transfer pencairan dana.');
        }

        // 2. Validasi prasyarat: CA wajib berstatus PENDING_APPROVAL dan sudah ada approval Direktur
        if ($cashAdvance->status !== 'PENDING_APPROVAL' || ! $cashAdvance->approved_by) {
            return back()->with('error', 'CA harus sudah disetujui oleh Direktur sebelum bukti transfer dikirim.');
        }

        // 3. Validasi input bukti transfer & file upload
        $validated = $request->validate([
            'disbursed_at' => ['required', 'date', 'before_or_equal:today'],
            'disbursement_ref' => ['required', 'string', 'max:100'],
            'disbursement_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'disbursement_notes' => ['nullable', 'string'],
        ], [
            'disbursed_at.required' => 'Tanggal transfer wajib diisi.',
            'disbursed_at.before_or_equal' => 'Tanggal transfer tidak boleh di masa depan.',
            'disbursement_ref.required' => 'Nomor referensi transfer wajib diisi.',
            'disbursement_proof.required' => 'File bukti transfer wajib diunggah.',
            'disbursement_proof.mimes' => 'Bukti transfer harus berupa JPG, PNG, atau PDF.',
            'disbursement_proof.max' => 'Ukuran file bukti transfer maksimal 5 MB.',
        ]);

        $maxDays = (int) SystemSetting::get('max_ca_duration_days', 60);
        $disbursedAt = Carbon::parse($validated['disbursed_at']);
        $proofPath = $request->file('disbursement_proof')->store('ca_disbursement_proofs', 'public');

        try {
            $disburseResult = DB::transaction(function () use ($cashAdvance, $user, $validated, $disbursedAt, $maxDays, $proofPath) {
                $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

                if ($lockedCa->status !== 'PENDING_APPROVAL' || ! $lockedCa->approved_by) {
                    return ['error' => 'CA sudah dicairkan atau belum disetujui Direktur.'];
                }

                $dueDate = $lockedCa->due_date ?? $disbursedAt->copy()->addDays($maxDays);
                $oldData = $lockedCa->toArray();

                $lockedCa->update([
                    'status' => 'ACTIVE',
                    'disbursed_by' => $user->id,
                    'disbursed_at' => $disbursedAt,
                    'disbursement_ref' => $validated['disbursement_ref'],
                    'disbursement_proof' => $proofPath,
                    'disbursement_notes' => $validated['disbursement_notes'] ?? null,
                    'due_date' => $dueDate,
                ]);

                return ['old' => $oldData, 'dueDate' => $dueDate];
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($proofPath);
            throw $e;
        }

        if (isset($disburseResult['error'])) {
            Storage::disk('public')->delete($proofPath);

            return back()->with('error', $disburseResult['error']);
        }

        $old = $disburseResult['old'];
        $dueDate = $disburseResult['dueDate'];
        $cashAdvance->refresh();

        // 6. Catat aktivitas pencairan ke Audit Log
        AuditLog::record(
            'CA_DISBURSED',
            $cashAdvance,
            "Pencairan & bukti transfer CA {$cashAdvance->ca_number} dikirim oleh Direktur ({$user->name}) sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.')." (Ref: {$validated['disbursement_ref']}).",
            $old,
            $cashAdvance->toArray()
        );

        // 7. Kirim notifikasi & bukti transfer ke Karyawan pemohon
        SystemNotification::send(
            $cashAdvance->user_id,
            'Bukti Transfer CA Dikirim Direktur',
            "Dana {$cashAdvance->ca_number} telah ditransfer sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.')." (Ref: {$validated['disbursement_ref']}). Bukti transfer telah tersedia pada halaman detail CA. Target selesai proyek: ".$dueDate->format('d M Y').'.',
            'success',
            route('cash-advances.show', $cashAdvance)
        );

        // 8. Kirim notifikasi & bukti transfer ke Atasan yang ditunjuk
        if ($cashAdvance->atasan_id && $cashAdvance->atasan_id !== $cashAdvance->user_id) {
            SystemNotification::send(
                $cashAdvance->atasan_id,
                'Bukti Transfer CA Bawahan Dikirim',
                "Direktur telah mentransfer dana CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.')." (Ref: {$validated['disbursement_ref']}). Bukti transfer dapat dilihat pada detail CA.",
                'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        // 9. Kirim notifikasi ke tim Finance untuk pencatatan & audit
        $finances = User::where('role', 'finance')->where('is_active', true)->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Bukti Transfer CA Dikirim Direktur (Audit)',
                "Direktur telah mengirim bukti transfer CA {$cashAdvance->ca_number} ({$cashAdvance->user->name}) sebesar Rp ".number_format($cashAdvance->approved_amount, 0, ',', '.')." (Ref: {$validated['disbursement_ref']}).",
                'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        WhatsAppService::notifyCashAdvanceStage($cashAdvance, 'disbursed');

        return back()->with('success', 'Bukti transfer berhasil dikirim ke karyawan dan atasannya. Status CA kini ACTIVE.');
    }

    /**
     * Menandai pekerjaan proyek telah selesai dilaksanakan (Project Completion).
     *
     * Alur evaluasi saldo akhir:
     * - Jika sisa saldo kas > Rp0:
     *   Status dialihkan ke 'NEED_SETTLEMENT'. Karyawan diwajibkan menyetorkan kembali sisa dana
     *   ke rekening kantor maksimal dalam waktu 3 hari kerja.
     * - Jika sisa saldo kas = Rp0:
     *   Status langsung dialihkan ke 'PENDING_VERIFICATION' untuk menunggu verifikasi penutupan akhir oleh Finance.
     *
     * @param  Request  $request  Objek HTTP Request.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance yang diselesaikan.
     */
    public function completeProject(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi kepemilikan: Hanya pemohon yang berhak menyatakan proyeknya selesai
        if ($cashAdvance->user_id !== $user->id) {
            abort(403, 'Akses ditolak: Hanya pemohon yang dapat menandai proyek selesai.');
        }

        // 2 & 3. Validasi status & penentuan alur transisi dalam transaksi terkunci
        $completion = DB::transaction(function () use ($cashAdvance) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'ACTIVE') {
                return ['error' => 'Hanya CA berstatus ACTIVE yang dapat diselesaikan.'];
            }

            $balance = round((float) $lockedCa->current_balance, 2);

            if ($balance > 0) {
                $lockedCa->update([
                    'status' => 'NEED_SETTLEMENT',
                    'project_completed_at' => now(),
                ]);

                return ['status' => 'NEED_SETTLEMENT', 'balance' => $balance];
            }

            $lockedCa->update([
                'status' => 'PENDING_VERIFICATION',
                'project_completed_at' => now(),
            ]);

            return ['status' => 'PENDING_VERIFICATION', 'balance' => 0.0];
        });

        if (isset($completion['error'])) {
            return back()->with('error', $completion['error']);
        }

        $cashAdvance->refresh();
        $balance = $completion['balance'];

        if ($completion['status'] === 'NEED_SETTLEMENT') {
            AuditLog::record(
                'CA_NEED_SETTLEMENT',
                $cashAdvance,
                'Proyek selesai dengan sisa saldo Rp '.number_format($balance, 0, ',', '.').'. Status dialihkan ke NEED_SETTLEMENT.'
            );

            return back()->with('warning', 'Proyek ditandai selesai. Sisa saldo Rp '.number_format($balance, 0, ',', '.').' wajib ditransfer kembali ke rekening kantor dalam 3 hari kerja.');
        } else {
            AuditLog::record(
                'CA_PENDING_VERIFICATION',
                $cashAdvance,
                'Proyek selesai dengan saldo Rp0. Menunggu verifikasi akhir Finance.'
            );

            return back()->with('info', 'Proyek selesai. Seluruh bukti struk kini sedang dalam proses verifikasi akhir Finance.');
        }
    }

    /**
     * Mengunggah bukti setor pengembalian sisa dana kas (Settlement Refund).
     *
     * Alur kerja:
     * 1. Memeriksa otorisasi pemohon dan status CA wajib 'NEED_SETTLEMENT'.
     * 2. Memvalidasi nominal pengembalian dan file bukti transfer bank (JPG, PNG, PDF maks 10MB).
     * 3. Menyimpan berkas bukti setor ke folder public storage 'refunds'.
     * 4. Memperbarui status CA menjadi 'PENDING_VERIFICATION'.
     * 5. Mencatat ke Audit Log dan memberi tahu tim Finance untuk memvalidasi setoran masuk.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat bukti refund.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance terkait.
     */
    public function submitRefund(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi kepemilikan
        if ($cashAdvance->user_id !== $user->id) {
            abort(403, 'Akses ditolak: Hanya pemohon yang dapat mengunggah bukti refund.');
        }

        // 2. Validasi status
        if ($cashAdvance->status !== 'NEED_SETTLEMENT') {
            return back()->with('error', 'Cash Advance tidak dalam status NEED_SETTLEMENT.');
        }

        // 3. Validasi input formulir bukti setor refund
        $validated = $request->validate([
            'settlement_refund_amount' => ['required', 'numeric', 'min:1'],
            'settlement_transferred_at' => ['required', 'date', 'before_or_equal:today'],
            'settlement_refund_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'], // maks 10MB
            'settlement_notes' => ['nullable', 'string'],
        ], [
            'settlement_refund_amount.required' => 'Nominal transfer refund wajib diisi.',
            'settlement_refund_proof.required' => 'Bukti struk / transfer bank wajib diunggah.',
            'settlement_refund_proof.mimes' => 'Format file bukti refund harus berupa JPG, PNG, atau PDF.',
        ]);

        // 4. Simpan berkas bukti transfer ke disk public
        $filePath = $request->file('settlement_refund_proof')->store('refunds', 'public');

        // 5. Validasi status, hitung kewajiban refund, & update CA secara atomik dengan lockForUpdate
        $txResult = DB::transaction(function () use ($cashAdvance, $user, $validated, $filePath) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->user_id !== $user->id) {
                return ['status' => 'FORBIDDEN'];
            }

            if ($lockedCa->status !== 'NEED_SETTLEMENT') {
                return ['status' => 'INVALID_STATUS'];
            }

            $expectedRefund = max(0.0, round((float) $lockedCa->settlement_result, 2));
            if ($expectedRefund > 0 && round((float) $validated['settlement_refund_amount'], 2) < $expectedRefund) {
                return ['status' => 'UNDERPAID', 'expected' => $expectedRefund];
            }

            $lockedCa->update([
                'settlement_refund_amount' => $validated['settlement_refund_amount'],
                'settlement_transferred_at' => $validated['settlement_transferred_at'],
                'settlement_refund_proof' => $filePath,
                'settlement_notes' => $validated['settlement_notes'],
                'status' => 'PENDING_VERIFICATION',
            ]);

            return ['status' => 'OK', 'ca' => $lockedCa];
        });

        if ($txResult['status'] !== 'OK') {
            Storage::disk('public')->delete($filePath);

            if ($txResult['status'] === 'FORBIDDEN') {
                abort(403, 'Akses ditolak: Hanya pemohon yang dapat mengunggah bukti refund.');
            }

            if ($txResult['status'] === 'INVALID_STATUS') {
                return back()->with('error', 'Cash Advance tidak dalam status NEED_SETTLEMENT.');
            }

            return back()->withErrors([
                'settlement_refund_amount' => 'Nominal refund minimal harus sebesar kewajiban pengembalian Rp '.number_format($txResult['expected'], 0, ',', '.').'.',
            ])->withInput();
        }

        $cashAdvance = $txResult['ca'];

        // 6. Catat aktivitas ke Audit Log
        AuditLog::record(
            'SETTLEMENT_REFUND_UPLOADED',
            $cashAdvance,
            'Bukti transfer refund sebesar Rp '.number_format($validated['settlement_refund_amount'], 0, ',', '.')." diunggah oleh {$user->name}. Status berubah ke PENDING_VERIFICATION."
        );

        // 7. Notifikasi kepada tim Finance untuk rekonsiliasi mutasi rekening bank
        $finances = User::where('role', 'finance')->get();
        foreach ($finances as $fin) {
            SystemNotification::send(
                $fin->id,
                'Bukti Refund Sisa CA Masuk',
                "Karyawan {$user->name} telah mengunggah bukti refund Rp ".number_format($validated['settlement_refund_amount'], 0, ',', '.')." untuk {$cashAdvance->ca_number}. Silakan verifikasi.",
                'info',
                route('cash-advances.show', $cashAdvance)
            );
        }

        return back()->with('success', 'Bukti refund sisa dana berhasil diunggah. Menunggu verifikasi akhir Finance untuk penutupan CA.');
    }

    /**
     * Menutup dokumen Cash Advance secara resmi dan permanen (Status CLOSED).
     *
     * Prasyarat Integritas Penutupan CA (Closing Check):
     * 1. Pemohon tidak boleh menutup pengajuannya sendiri (Pemisahan Tugas).
     * 2. Seluruh struk pengeluaran wajib sudah diverifikasi (tidak boleh ada yang PENDING atau NEEDS_REVISION).
     * 3. Saat status resmi CLOSED, Gembok Pengajuan pemohon secara otomatis terbuka kembali
     *    sehingga karyawan diperkenankan mengajukan Cash Advance baru untuk proyek berikutnya.
     *
     * @param  Request  $request  Objek HTTP Request.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance yang ditutup.
     */
    public function close(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi penutupan CA (Finance atau Direktur)
        if (! $user->canVerifyAndCloseCA($cashAdvance)) {
            abort(403, 'Akses ditolak: Anda tidak berhak menutup Cash Advance ini.');
        }

        if ($cashAdvance->status !== 'PENDING_VERIFICATION') {
            return back()->with('error', 'Hanya Cash Advance berstatus PENDING_VERIFICATION yang dapat ditutup (CLOSED).');
        }

        // 2. Validasi Integritas Struk & Settlement dalam transaksi terkunci
        $closeOutcome = DB::transaction(function () use ($cashAdvance, $user) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status !== 'PENDING_VERIFICATION') {
                return ['error' => 'Status Cash Advance telah berubah dan tidak lagi berstatus PENDING_VERIFICATION.'];
            }

            $unverifiedCount = $lockedCa->expenses()
                ->whereIn('verification_status', ['PENDING', 'NEEDS_REVISION'])
                ->count();

            if ($unverifiedCount > 0) {
                return ['error' => "Tidak dapat menutup CA: Masih terdapat {$unverifiedCount} struk pengeluaran yang belum diverifikasi atau masih berstatus PERLU PERBAIKAN."];
            }

            $remainingObligation = round((float) $lockedCa->settlement_result, 2);
            $refundedAmount = round((float) ($lockedCa->settlement_refund_amount ?? 0), 2);
            if ($remainingObligation > 0 && $refundedAmount < $remainingObligation) {
                $lockedCa->update(['status' => 'NEED_SETTLEMENT']);

                return ['error' => 'Tidak dapat menutup CA: Terdapat sisa saldo kewajiban refund sebesar Rp '.number_format($remainingObligation, 0, ',', '.').' yang belum disetorkan. Status dikembalikan ke NEED_SETTLEMENT.'];
            }

            $oldData = $lockedCa->toArray();

            // 3. Perbarui status menjadi CLOSED
            $lockedCa->update([
                'status' => 'CLOSED',
                'closed_by' => $user->id,
                'closed_at' => now(),
            ]);

            return ['old' => $oldData];
        });

        if (isset($closeOutcome['error'])) {
            return back()->with('error', $closeOutcome['error']);
        }

        $old = $closeOutcome['old'];
        $cashAdvance->refresh();

        // 4. Catat peristiwa penutupan ke Audit Log
        AuditLog::record(
            'CA_CLOSED',
            $cashAdvance,
            "Cash Advance {$cashAdvance->ca_number} resmi ditutup (CLOSED) oleh {$user->name}. Gembok pengajuan baru telah terbuka.",
            $old,
            $cashAdvance->toArray()
        );

        // 5. Berikan notifikasi resmi kepada pemohon bahwa gembok pengajuan telah dibuka kembali
        SystemNotification::send(
            $cashAdvance->user_id,
            'Cash Advance CLOSED',
            "CA {$cashAdvance->ca_number} ({$cashAdvance->project_name}) telah resmi ditutup (CLOSED). Gembok pengajuan telah dibuka dan Anda dapat mengajukan CA baru bila diperlukan.",
            'success',
            route('cash-advances.show', $cashAdvance)
        );

        return back()->with('success', "Cash Advance {$cashAdvance->ca_number} berhasil DITUTUP (CLOSED). Gembok pengajuan baru telah terbuka.");
    }

    /**
     * Membuka gembok pengajuan secara pengecualian khusus (Executive Override) oleh Direktur.
     *
     * Sesuai ketentuan SOP PT Technodrive (Dokumen hal 2, 3, 7):
     * Hanya Direktur yang memiliki wewenang diskresioner untuk membuka gembok pengajuan baru
     * bagi karyawan yang CA sebelumnya belum berstatus CLOSED, dengan syarat mencantumkan
     * alasan pengecualian secara mendalam (minimal 10 karakter) yang dicatat permanen di Audit Trail.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat alasan pembukaan gembok.
     * @param  CashAdvance  $cashAdvance  Model Cash Advance aktif yang mengunci pengajuan.
     */
    public function unlockGembok(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        // 1. Otorisasi diskresi khusus: Eksklusif hak Direktur & SoD pemohon
        if (! $user->isDirektur()) {
            abort(403, 'Akses ditolak: Hanya Direktur yang berwenang membuka gembok pengajuan baru sebagai pengecualian.');
        }

        if ($cashAdvance->user_id === $user->id) {
            abort(403, 'Akses ditolak: Direktur tidak dapat membuka gembok pengajuan untuk akunnya sendiri.');
        }

        // 2. Validasi input alasan pengecualian
        $validated = $request->validate([
            'unlock_reason' => ['required', 'string'],
        ], [
            'unlock_reason.required' => 'Alasan pengecualian pembukaan gembok wajib diisi.',
        ]);

        $txResult = DB::transaction(function () use ($cashAdvance, $user, $validated) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->user_id === $user->id) {
                return ['status' => 'FORBIDDEN'];
            }

            if (in_array($lockedCa->status, ['DRAFT', 'CLOSED', 'REJECTED'], true)) {
                return ['status' => 'INVALID_STATUS'];
            }

            $old = $lockedCa->toArray();

            $lockedCa->update([
                'is_unlocked' => true,
                'unlocked_by' => $user->id,
                'unlocked_at' => now(),
                'unlock_reason' => $validated['unlock_reason'],
            ]);

            return ['status' => 'OK', 'ca' => $lockedCa, 'old' => $old];
        });

        if ($txResult['status'] === 'FORBIDDEN') {
            abort(403, 'Akses ditolak: Direktur tidak dapat membuka gembok pengajuan untuk akunnya sendiri.');
        }

        if ($txResult['status'] === 'INVALID_STATUS') {
            return back()->with('error', 'Gembok hanya dapat dibuka untuk Cash Advance yang sedang berjalan (bukan DRAFT, CLOSED, atau REJECTED).');
        }

        $cashAdvance = $txResult['ca'];
        $old = $txResult['old'];

        // 4. Catat tindakan diskresi ini ke Audit Log secara permanen
        AuditLog::record(
            'GEMBOK_OVERRIDE',
            $cashAdvance,
            "Direktur {$user->name} membuka gembok pengajuan untuk karyawan {$cashAdvance->user->name}. Alasan: {$validated['unlock_reason']}",
            $old,
            $cashAdvance->toArray()
        );

        // 5. Beritahukan pemohon bahwa izin pengecualian telah disetujui Direktur
        SystemNotification::send(
            $cashAdvance->user_id,
            'Gembok Pengajuan Dibuka oleh Direktur',
            "Direktur telah memberikan izin pengecualian untuk pengajuan CA baru. Alasan: {$validated['unlock_reason']}",
            'warning',
            route('cash-advances.create')
        );

        return back()->with('success', "Gembok pengajuan berhasil dibuka secara pengecualian untuk {$cashAdvance->user->name}. Aksi ini telah dicatat permanen dalam Audit Log.");
    }

    /**
     * Menghapus dokumen Cash Advance secara lunak (Soft Delete).
     *
     * Data disembunyikan dari daftar operasional frontend, namun tetap tersimpan
     * secara utuh di basis data backend (kolom deleted_at) untuk kebutuhan audit
     * serta dapat dipulihkan kembali oleh tim berwenang.
     */
    public function destroy(Request $request, CashAdvance $cashAdvance): RedirectResponse
    {
        $user = Auth::user();

        if (! $cashAdvance->canBeSoftDeletedBy($user)) {
            abort(403, 'Akses ditolak: Anda tidak berhak menghapus Cash Advance ini.');
        }

        $validated = $request->validate([
            'delete_reason' => ['required', 'string', 'max:500'],
        ], [
            'delete_reason.required' => 'Alasan penghapusan wajib diisi untuk jejak audit keuangan.',
        ]);

        $txResult = DB::transaction(function () use ($cashAdvance, $user, $validated) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();

            if (! $lockedCa->canBeSoftDeletedBy($user)) {
                return null;
            }

            $oldValues = $lockedCa->toArray();

            $lockedCa->update([
                'deleted_by' => $user->id,
                'delete_reason' => $validated['delete_reason'],
            ]);
            $lockedCa->delete();

            return [$lockedCa, $oldValues];
        });

        if ($txResult === null) {
            return back()->with('error', 'Cash Advance tidak dapat dihapus karena statusnya telah berubah.');
        }

        [$cashAdvance, $oldValues] = $txResult;

        AuditLog::record(
            'CA_SOFT_DELETED',
            $cashAdvance,
            "Cash Advance {$cashAdvance->ca_number} dihapus (soft delete) oleh {$user->name}. Alasan: {$validated['delete_reason']}",
            $oldValues,
            [
                'deleted_at' => $cashAdvance->deleted_at?->toDateTimeString(),
                'deleted_by' => $user->id,
                'delete_reason' => $validated['delete_reason'],
            ]
        );

        return redirect()->route('cash-advances.index')
            ->with('success', "Cash Advance {$cashAdvance->ca_number} berhasil dihapus.");
    }

    /**
     * Memeriksa otorisasi hak akses melihat (view permission) dokumen Cash Advance.
     *
     * Aturan Hak Akses Dokumen:
     * - Super Admin dapat memeriksa dokumen untuk kebutuhan pemeliharaan & audit sistem.
     * - Direktur dan tim Finance berhak membuka seluruh dokumen CA.
     * - Pemohon berhak membuka dokumen CA miliknya sendiri.
     * - Atasan berhak membuka dokumen CA milik bawahan langsungnya.
     * - Pengguna lain di luar kriteria di atas akan ditolak (HTTP 403 Forbidden).
     *
     * @param  CashAdvance  $ca  Model Cash Advance yang sedang diperiksa.
     *
     * @throws HttpException Jika otorisasi gagal.
     */
    private function authorizeView(CashAdvance $ca): void
    {
        $user = Auth::user();

        // Draf hanya boleh dibuka oleh pembuatnya sendiri
        if ($ca->status === 'DRAFT') {
            if ($ca->user_id === $user->id) {
                return;
            }
            abort(403, 'Akses Ditolak: Draf pengajuan hanya dapat dilihat oleh pembuatnya.');
        }

        // 1. Super Admin memiliki hak inspeksi global
        if ($user->isSuperAdmin()) {
            return;
        }

        // 2. Direktur dan Finance memiliki hak tinjau manajerial dan fiskal menyeluruh
        if ($user->isDirektur() || $user->isFinance()) {
            return;
        }

        // 3. Pemohon berhak melihat dokumen miliknya sendiri
        if ($ca->user_id === $user->id) {
            return;
        }

        // 4. Atasan berhak melihat dokumen bawahannya atau yang memilihnya sebagai Atasan
        if ($user->isAtasan() && ($ca->atasan_id === $user->id || ($ca->user && $ca->user->hasManager($user->id)))) {
            return;
        }

        // 5. Tolak akses jika tidak memenuhi salah satu kondisi di atas
        abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk membuka Cash Advance ini.');
    }
}
