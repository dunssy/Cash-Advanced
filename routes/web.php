<?php

use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CashAdvanceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SoftDeleteArchiveController;
use App\Http\Controllers\TagManagementController;
use App\Http\Controllers\TopUpController;
use App\Http\Controllers\VerificationController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\CashAdvance;
use App\Models\Expense;
use App\Models\ExpenseAttachment;
use App\Models\TopUp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Authenticationss
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
// Oauth Google Login Routes
Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Protected Routes
Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // User Profile & Settings
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Cash Advance Lifecycle
    Route::get('/cash-advances', [CashAdvanceController::class, 'index'])->name('cash-advances.index');
    Route::get('/cash-advances/drafts', [CashAdvanceController::class, 'drafts'])->name('cash-advances.drafts');
    Route::get('/cash-advances/create', [CashAdvanceController::class, 'create'])->name('cash-advances.create');
    Route::post('/cash-advances', [CashAdvanceController::class, 'store'])->name('cash-advances.store');
    Route::post('/cash-advances/ckeditor-upload', [CashAdvanceController::class, 'uploadEditorImage'])->name('cash-advances.ckeditor-upload');
    Route::get('/cash-advances/{cashAdvance}', [CashAdvanceController::class, 'show'])->name('cash-advances.show');
    Route::get('/cash-advances/{cashAdvance}/edit', [CashAdvanceController::class, 'edit'])->name('cash-advances.edit');
    Route::put('/cash-advances/{cashAdvance}', [CashAdvanceController::class, 'update'])->name('cash-advances.update');
    Route::post('/cash-advances/{cashAdvance}/submit', [CashAdvanceController::class, 'submitDraft'])->name('cash-advances.submit');
    Route::put('/cash-advances/{cashAdvance}/rab', [CashAdvanceController::class, 'updateRab'])->name('cash-advances.rab.update');
    Route::delete('/cash-advances/{cashAdvance}/rab/{item}', [CashAdvanceController::class, 'deleteRabItem'])->name('cash-advances.rab.destroy');
    Route::post('/cash-advances/{cashAdvance}/approve', [CashAdvanceController::class, 'approve'])->name('cash-advances.approve');
    Route::post('/cash-advances/{cashAdvance}/reject', [CashAdvanceController::class, 'reject'])->name('cash-advances.reject');
    Route::post('/cash-advances/{cashAdvance}/disburse', [CashAdvanceController::class, 'disburse'])->name('cash-advances.disburse');
    Route::post('/cash-advances/{cashAdvance}/complete-project', [CashAdvanceController::class, 'completeProject'])->name('cash-advances.complete-project');
    Route::post('/cash-advances/{cashAdvance}/submit-refund', [CashAdvanceController::class, 'submitRefund'])->name('cash-advances.submit-refund');
    Route::post('/cash-advances/{cashAdvance}/close', [CashAdvanceController::class, 'close'])->name('cash-advances.close');
    Route::post('/cash-advances/{cashAdvance}/unlock-gembok', [CashAdvanceController::class, 'unlockGembok'])->name('cash-advances.unlock-gembok');
    Route::delete('/cash-advances/{cashAdvance}', [CashAdvanceController::class, 'destroy'])->name('cash-advances.destroy');

    // Expense Tracking
    Route::get('/cash-advances/{cashAdvance}/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/cash-advances/{cashAdvance}/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::post('/expenses/{expense}/void', [ExpenseController::class, 'voidExpense'])->name('expenses.void');
    Route::post('/expenses/{expense}/approve-lost-receipt', [ExpenseController::class, 'approveLostReceipt'])->name('expenses.approve-lost-receipt');

    // Expense Verification
    Route::post('/expenses/{expense}/verify', [VerificationController::class, 'verifyExpense'])->name('expenses.verify');

    // Top-Up Management
    Route::post('/cash-advances/{cashAdvance}/top-ups', [TopUpController::class, 'store'])->name('top-ups.store');
    Route::delete('/top-ups/{topUp}', [TopUpController::class, 'destroy'])->name('top-ups.destroy');
    Route::post('/top-ups/{topUp}/approve-atasan', [TopUpController::class, 'approveAtasan'])->name('top-ups.approve-atasan');
    Route::post('/top-ups/{topUp}/approve-finance', [TopUpController::class, 'approveFinance'])->name('top-ups.approve-finance');
    Route::post('/top-ups/{topUp}/approve-direktur', [TopUpController::class, 'approveDirektur'])->name('top-ups.approve-direktur');
    Route::post('/top-ups/{topUp}/reject', [TopUpController::class, 'reject'])->name('top-ups.reject');
    Route::post('/top-ups/{topUp}/disburse', [TopUpController::class, 'disburse'])->name('top-ups.disburse');

    // Reports (4 Core Reports)
    Route::get('/reports/rincian-ca', [ReportController::class, 'rincianCA'])->name('reports.rincian-ca');
    Route::get('/reports/rekap-bulanan', [ReportController::class, 'rekapBulanan'])->name('reports.rekap-bulanan');
    Route::get('/reports/outstanding', [ReportController::class, 'outstanding'])->name('reports.outstanding');
    Route::get('/reports/rekap-karyawan', [ReportController::class, 'rekapKaryawan'])->name('reports.rekap-karyawan');

    // Audit Trail & Arsip Soft Delete
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/soft-deletes', [SoftDeleteArchiveController::class, 'index'])->name('soft-deletes.index');
    Route::post('/soft-deletes/cash-advances/{id}/restore', [SoftDeleteArchiveController::class, 'restoreCashAdvance'])->name('soft-deletes.cash-advances.restore');
    Route::post('/soft-deletes/expenses/{id}/restore', [SoftDeleteArchiveController::class, 'restoreExpense'])->name('soft-deletes.expenses.restore');
    Route::post('/soft-deletes/top-ups/{id}/restore', [SoftDeleteArchiveController::class, 'restoreTopUp'])->name('soft-deletes.top-ups.restore');

    // Manajemen Tag Divisi (Atasan, Direktur, Super Admin)
    Route::get('/tag-divisi', [TagManagementController::class, 'index'])->name('tags.index');
    Route::put('/tag-divisi/{user}', [TagManagementController::class, 'update'])->name('tags.update');

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');

    // Super Admin Routes
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');

        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
    });

    // Fallback to serve uploaded public storage files when symlink is not available (authenticated & authorized only)
    Route::get('/storage/{path}', function (Request $request, string $path) {
        $normalizedPath = ltrim(str_replace('\\', '/', $path), '/');
        $filePath = storage_path('app/public/'.$normalizedPath);
        $basePath = realpath(storage_path('app/public'));
        $resolvedPath = realpath($filePath);

        if (! $basePath || ! $resolvedPath || ! str_starts_with($resolvedPath, $basePath.DIRECTORY_SEPARATOR) || ! is_file($resolvedPath)) {
            abort(404);
        }

        $user = $request->user();

        if (! str_starts_with($normalizedPath, 'avatars/')) {
            $ca = CashAdvance::withTrashed()
                ->where('attachment_path', $normalizedPath)
                ->orWhere('disbursement_proof', $normalizedPath)
                ->orWhere('settlement_refund_proof', $normalizedPath)
                ->first();

            if (! $ca) {
                $attachment = ExpenseAttachment::where('file_path', $normalizedPath)->with('expense.cashAdvance')->first();
                $ca = $attachment?->expense?->cashAdvance;
            }
            if (! $ca) {
                $expense = Expense::withTrashed()->where('lost_receipt_proof', $normalizedPath)->with('cashAdvance')->first();
                $ca = $expense?->cashAdvance;
            }
            if (! $ca) {
                $topUp = TopUp::withTrashed()->where('disbursement_proof', $normalizedPath)->with('cashAdvance')->first();
                $ca = $topUp?->cashAdvance;
            }

            if (! $ca) {
                abort(403, 'Akses ditolak: dokumen tidak terdaftar atau tidak memiliki izin akses.');
            }

            if (! $user->isFinance() && ! $user->isDirektur() && ! $user->isSuperAdmin()) {
                if ($user->isKaryawan() && $ca->user_id !== $user->id) {
                    abort(403, 'Akses ditolak: Anda hanya dapat mengakses dokumen Cash Advance milik Anda sendiri.');
                }
                if ($user->isAtasan()) {
                    $subordinateIds = $user->subordinates()->pluck('id')->toArray();
                    if ($ca->user_id !== $user->id && $ca->atasan_id !== $user->id && ! in_array($ca->user_id, $subordinateIds, true)) {
                        abort(403, 'Akses ditolak: Anda tidak memiliki wewenang mengakses dokumen ini.');
                    }
                }
            }
        }

        $mimeType = mime_content_type($resolvedPath) ?: 'application/octet-stream';
        $inlineSafeMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
        $headers = [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ];
        if (! in_array($mimeType, $inlineSafeMimes, true)) {
            $headers['Content-Disposition'] = 'attachment; filename="'.basename($resolvedPath).'"';
        }

        return response()->file($resolvedPath, $headers);
    })->where('path', '.*')->name('storage.local.file');
});
