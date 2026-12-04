<?php

namespace App\Http\Controllers;

use App\Models\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Mengelola daftar dan status baca notifikasi internal pengguna.
 */
class NotificationController extends Controller
{
    public function index(): View
    {
        $notifications = Auth::user()->notifications()->paginate(20);

        return view('notifications.index', compact('notifications'));
    }

    public function markAsRead(SystemNotification $notification): RedirectResponse
    {
        // Pengguna hanya boleh menandai notifikasinya sendiri
        if ($notification->user_id !== Auth::id()) {
            abort(403, 'Anda tidak memiliki hak untuk mengakses notifikasi ini.');
        }

        $notification->update(['is_read' => true]);

        // Hanya izinkan redirect ke rute internal aplikasi
        if ($notification->link && (str_starts_with($notification->link, url('/')) || str_starts_with($notification->link, '/'))) {
            return redirect($notification->link);
        }

        return back();
    }

    public function markAllAsRead(): RedirectResponse
    {
        Auth::user()->notifications()->where('is_read', false)->update(['is_read' => true]);

        return back()->with('success', 'Semua notifikasi telah ditandai dibaca.');
    }
}
