<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Mengelola verifikasi bukti pengeluaran (struk/nota) oleh Finance atau Direktur.
 */
class VerificationController extends Controller
{
    public function verifyExpense(Request $request, Expense $expense): RedirectResponse
    {
        $user = Auth::user();
        $cashAdvance = $expense->cashAdvance;

        // Pemisahan tugas: pemohon tidak boleh memverifikasi pengeluarannya sendiri
        if (! $user->canVerifyAndCloseCA($cashAdvance)) {
            abort(403, 'Akses ditolak: Anda tidak memiliki hak untuk memverifikasi struk pada Cash Advance ini.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:VALID,NEEDS_REVISION,REJECTED'],
            'verification_notes' => ['nullable', 'string'],
        ]);

        $status = $validated['status'];
        $notes = $validated['verification_notes'];

        // Status Perlu Perbaikan atau Ditolak wajib menyertakan alasan
        if (($status === 'NEEDS_REVISION' || $status === 'REJECTED') && empty($notes)) {
            return back()->with('error', 'Catatan verifikasi wajib diisi untuk status Perlu Perbaikan atau Ditolak.');
        }

        $verifyOutcome = DB::transaction(function () use ($cashAdvance, $expense, $user, $status, $notes) {
            $lockedCa = CashAdvance::whereKey($cashAdvance->id)->lockForUpdate()->firstOrFail();
            $lockedExpense = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($lockedCa->status === 'CLOSED') {
                return ['error' => 'Tidak dapat memverifikasi struk karena Cash Advance sudah berstatus CLOSED.'];
            }
            if ($lockedExpense->verification_status === 'VOID') {
                return ['error' => 'Transaksi yang sudah berstatus VOID tidak dapat diverifikasi kembali.'];
            }
            if ($status === 'VALID' && $lockedExpense->is_lost_receipt && ! $lockedExpense->lost_receipt_approved_by) {
                return ['error' => 'Transaksi hilang struk wajib disetujui oleh Atasan/Direktur terlebih dahulu sebelum dapat diverifikasi VALID.'];
            }

            $lockedExpense->update([
                'verification_status' => $status,
                'verified_by' => $user->id,
                'verified_at' => now(),
                'verification_notes' => $notes,
            ]);

            return ['ok' => true];
        });

        if (isset($verifyOutcome['error'])) {
            return back()->with('error', $verifyOutcome['error']);
        }

        $expense->refresh();

        $actionDesc = match ($status) {
            'VALID' => 'diverifikasi VALID',
            'NEEDS_REVISION' => 'ditandai PERLU PERBAIKAN',
            'REJECTED' => 'DITOLAK (saldo dipulihkan dan menjadi kewajiban karyawan)',
        };

        AuditLog::record(
            'EXPENSE_VERIFIED',
            $expense,
            "Struk transaksi #{$expense->id} ({$expense->description}) {$actionDesc} oleh {$user->name}. Catatan: {$notes}"
        );

        $notifType = match ($status) {
            'VALID' => 'success',
            'NEEDS_REVISION' => 'warning',
            'REJECTED' => 'danger',
        };

        $notifTitle = match ($status) {
            'VALID' => 'Struk Pengeluaran Disetujui (Valid)',
            'NEEDS_REVISION' => 'Struk Perlu Perbaikan!',
            'REJECTED' => 'Struk Pengeluaran Ditolak',
        };

        SystemNotification::send(
            $expense->user_id,
            $notifTitle,
            "Transaksi '{$expense->description}' ({$cashAdvance->ca_number}) {$actionDesc}. ".($notes ? "Catatan: {$notes}" : ''),
            $notifType,
            route('cash-advances.show', $cashAdvance)
        );

        return back()->with('success', "Status struk pengeluaran berhasil diperbarui menjadi {$status}.");
    }
}
