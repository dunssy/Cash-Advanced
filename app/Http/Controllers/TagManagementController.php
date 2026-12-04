<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TagManagementController extends Controller
{
    public function index(Request $request): View
    {
        $actor = Auth::user();
        if (! $actor->canManageTags()) {
            abort(403, 'Akses ditolak: Hanya Atasan, Direktur, atau Super Admin yang dapat mengelola tag divisi.');
        }

        $query = User::with(['manager', 'managers'])->orderBy('name');

        if ($actor->isAtasan() && ! $actor->isDirektur() && ! $actor->isSuperAdmin()) {
            $allowedIds = $actor->allSubordinateIds();
            $query->whereIn('id', $allowedIds);
        } elseif ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%");
            });
        }

        $users = $query->get();
        $allAtasans = ($actor->isSuperAdmin() || $actor->isDirektur())
            ? User::whereIn('role', ['atasan', 'direktur'])->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('tags.index', compact('users', 'allAtasans'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $actor = Auth::user();
        if (! $actor->canManageTags()) {
            abort(403, 'Akses ditolak: Hanya Atasan, Direktur, atau Super Admin yang dapat membuat atau mengubah tag divisi.');
        }

        if ($actor->isAtasan() && ! $actor->isDirektur() && ! $actor->isSuperAdmin()) {
            if ($user->id === $actor->id || $user->isAtasan()) {
                abort(403, 'Akses ditolak: Tag divisi Atasan hanya dapat ditambahkan atau diubah oleh Direktur.');
            }

            if (! $user->hasManager($actor->id)) {
                abort(403, 'Akses ditolak: Anda hanya dapat mengelola tag divisi bawahan Anda sendiri.');
            }
        }

        // Admin / Direktur dapat memasangkan atasan langsung dari halaman Kelola Tag Divisi
        if (($actor->isSuperAdmin() || $actor->isDirektur()) && $request->has('sync_managers')) {
            $request->validate([
                'manager_ids' => ['nullable', 'array'],
                'manager_ids.*' => ['integer', 'exists:users,id'],
            ]);

            $managerIds = collect($request->input('manager_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0 && $id !== (int) $user->id)
                ->unique()
                ->values()
                ->all();

            $user->update(['manager_id' => $managerIds[0] ?? null]);
            $user->managers()->sync($managerIds);
            $user->refresh();
        }

        if ($user->isKaryawan() && ! $user->hasAnyAtasan()) {
            return back()->with('error', "Karyawan {$user->name} belum memiliki atasan sehingga belum dapat diberikan tag divisi.");
        }

        $departmentsInput = $request->input('departments', []);
        if (is_string($departmentsInput)) {
            $departmentsInput = array_filter(array_map('trim', preg_split('/[,;]+/', $departmentsInput)));
        }
        $tags = is_array($departmentsInput)
            ? array_slice(array_values(array_unique(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $departmentsInput)))), 0, 10)
            : [];

        $oldDept = $user->department;
        $user->update(['department' => $tags ?: null]);

        AuditLog::record(
            'USER_TAG_UPDATED',
            $user,
            "Tag divisi {$user->name} diperbarui oleh {$actor->name}: ".(! empty($tags) ? implode(', ', $tags) : 'Kosong'),
            ['department' => $oldDept],
            ['department' => $user->department]
        );

        return back()->with('success', "Tag divisi untuk {$user->name} berhasil diperbarui.");
    }
}
