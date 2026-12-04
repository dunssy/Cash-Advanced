<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Penelusuran Audit Trail sistem (immutable), dibatasi untuk Direktur, Finance, dan Super Admin.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();

        // Otorisasi peran sesuai ketentuan tata kelola sistem
        if (! $user->isDirektur() && ! $user->isFinance() && ! $user->isSuperAdmin()) {
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk meninjau Audit Trail sistem.');
        }

        $query = AuditLog::with('user')->orderByDesc('created_at');

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('user_name', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('record_type', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(5)->withQueryString();

        $actions = AuditLog::select('action')->distinct()->pluck('action');

        return view('audit_logs.index', compact('logs', 'actions'));
    }
}
