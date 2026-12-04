<?php

namespace App\Http\Controllers;

use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\TopUp;
use App\Services\ReminderService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Menyajikan ringkasan metrik dan aktivitas dashboard sesuai peran pengguna.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        ReminderService::checkAllReminders();

        $user = Auth::user();
        $now = Carbon::now();

        // Sesuai SOP PT Technodrive: satu karyawan hanya boleh memiliki satu CA aktif sekaligus
        $activeCA = CashAdvance::where('status', 'ACTIVE')
            ->where('user_id', $user->id)
            ->first();

        $lockingCA = $user->getActiveLockingCA();
        $hasLock = $user->hasActiveLock();

        // Pengajuan CA milik pengguna (atau yang melibatkan pengguna di RAB) yang berstatus Menunggu Approval
        $myPendingCAs = CashAdvance::with(['user', 'atasanApprover', 'approver'])
            ->where('status', 'PENDING_APPROVAL')
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereHas('items', function ($iq) use ($user) {
                        $iq->where('user_id', $user->id);
                    });
            })
            ->orderByDesc('created_at')
            ->get();

        // 3. Inisialisasi struktur array metrik dashboard
        $stats = [
            'my_active_ca' => $activeCA,
            'my_pending_cas' => $myPendingCAs,
            'my_locking_ca' => $lockingCA,
            'has_lock' => $hasLock,
            'pending_approval_count' => 0,
            'pending_verification_count' => 0,
            'pending_disbursement_count' => 0,
            'overdue_count' => 0,
            'total_active_float' => 0,
            'pending_topup_count' => 0,
        ];

        // Daftar ID bawahan langsung (hanya berlaku untuk peran Atasan)
        $subordinateIds = $user->allSubordinateIds();

        // 4. Kalkulasi metrik spesifik untuk peran Atasan (Managerial View)
        if ($user->isAtasan()) {
            // Jumlah pengajuan CA yang menanti persetujuan Atasan (baik dipilih saat pengajuan maupun bawahan langsung)
            $stats['pending_approval_count'] = CashAdvance::where(function ($q) use ($user, $subordinateIds) {
                $q->where('atasan_id', $user->id)
                    ->orWhere(function ($sq) use ($subordinateIds) {
                        $sq->whereNull('atasan_id')->whereIn('user_id', $subordinateIds);
                    });
            })
                ->where('status', 'PENDING_APPROVAL')
                ->whereNull('atasan_approved_by')
                ->whereNull('approved_by')
                ->count();

            // Jumlah pengajuan Top-Up bawahan yang menanti persetujuan Atasan
            $stats['pending_topup_count'] = TopUp::whereIn('user_id', $subordinateIds)
                ->where('status', 'PENDING_ATASAN')
                ->whereHas('cashAdvance')
                ->count();
        }

        // 5. Kalkulasi metrik spesifik untuk peran Finance (Audit & Verification View)
        if ($user->isFinance()) {
            // Finance hanya mengecek / audit (tidak mencairkan dana CA)
            $stats['pending_disbursement_count'] = 0;

            // Jumlah struk/bukti pengeluaran yang menanti proses audit & verifikasi oleh Finance
            $stats['pending_verification_count'] = Expense::where('verification_status', 'PENDING')
                ->whereHas('cashAdvance')
                ->count();

            // Jumlah Top-Up yang menanti tinjauan Finance
            $stats['pending_topup_count'] = TopUp::whereIn('status', ['PENDING_FINANCE'])
                ->whereHas('cashAdvance')
                ->count();

            // Jumlah CA yang telah melampaui batas waktu penyelesaian (lewat jatuh tempo / overdue)
            $stats['overdue_count'] = CashAdvance::where('status', '!=', 'CLOSED')
                ->where('status', '!=', 'REJECTED')
                ->whereNotNull('due_date')
                ->where('due_date', '<', $now)
                ->count();

            // Total dana operasional perusahaan yang sedang berada di tangan pemegang CA (Active Float)
            $stats['total_active_float'] = CashAdvance::where('status', 'ACTIVE')->get()->sum->current_balance;
        }

        // 6. Kalkulasi metrik spesifik untuk peran Direktur (Executive View)
        if ($user->isDirektur()) {
            // Direktur menyetujui CA yang sudah disetujui Atasan atau diajukan langsung oleh Atasan/Finance
            $stats['pending_approval_count'] = CashAdvance::where('status', 'PENDING_APPROVAL')
                ->whereNull('approved_by')
                ->where(function ($q) {
                    $q->whereNotNull('atasan_approved_by')
                        ->orWhereHas('user', function ($uq) {
                            $uq->whereIn('role', ['atasan', 'finance']);
                        });
                })
                ->count();

            // Antrean transfer & kirim bukti transfer oleh Direktur
            $stats['pending_disbursement_count'] = CashAdvance::where('status', 'PENDING_APPROVAL')
                ->whereNotNull('approved_by')
                ->count();

            // Pengajuan Top-Up bernominal besar / melampaui batas yang membutuhkan persetujuan Direktur
            $stats['pending_topup_count'] = TopUp::where('status', 'PENDING_DIREKTUR')
                ->whereHas('cashAdvance')
                ->count();

            // Total CA yang berstatus jatuh tempo (Overdue) di seluruh organisasi
            $stats['overdue_count'] = CashAdvance::where('status', '!=', 'CLOSED')
                ->where('status', '!=', 'REJECTED')
                ->whereNotNull('due_date')
                ->where('due_date', '<', $now)
                ->count();

            // Total saldo kas mengambang (Active Float) yang sedang berjalan
            $stats['total_active_float'] = CashAdvance::where('status', 'ACTIVE')->get()->sum->current_balance;

            // Jumlah struk yang menanti verifikasi
            $stats['pending_verification_count'] = Expense::where('verification_status', 'PENDING')
                ->whereHas('cashAdvance')
                ->count();
        }

        // 7. Pengambilan data pengajuan Cash Advance terbaru sesuai pembatasan akses data (Data Scoping)
        // CA yang berstatus ACTIVE selalu diutamakan berada di paling atas
        $recentCAsQuery = CashAdvance::with(['user', 'approver', 'disburser', 'expenses', 'topUps'])
            ->orderByRaw("CASE WHEN status = 'ACTIVE' THEN 0 WHEN status = 'PENDING_APPROVAL' THEN 1 ELSE 2 END ASC")
            ->orderByDesc('created_at');

        if ($user->isKaryawan()) {
            // Karyawan hanya melihat data miliknya sendiri
            $recentCAsQuery->where('user_id', $user->id);
        } elseif ($user->isAtasan()) {
            // Atasan dapat melihat pengajuan miliknya dan seluruh bawahan langsungnya
            $recentCAsQuery->where(function ($q) use ($user, $subordinateIds) {
                $q->where('user_id', $user->id)
                    ->orWhereIn('user_id', $subordinateIds);
            });
        } elseif ($user->isSuperAdmin()) {
            // Super Admin melihat sampel data ringkas sistem
            $recentCAsQuery->take(5);
        }

        $recentCAs = $recentCAsQuery->take(10)->get();

        // 8. Ambil notifikasi terkini yang belum dibaca untuk interaksi pengguna
        $notifications = $user->unreadNotifications()->take(5)->get();

        // 9. Kirimkan seluruh data analitik ke antarmuka dashboard
        return view('dashboard.index', compact('stats', 'recentCAs', 'notifications'));
    }
}
