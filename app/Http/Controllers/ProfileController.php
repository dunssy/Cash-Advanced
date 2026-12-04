<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Mengelola pengaturan profil pribadi pengguna yang sedang login. Role tetap terkunci (read-only).
 */
class ProfileController extends Controller
{
    public function edit(): View
    {
        $user = Auth::user();
        $user->load('manager');

        return view('profile.edit', compact('user'));
    }

    public function update(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'phone' => ['nullable', 'string', 'max:20'],
            'department' => ['nullable'],
            'departments' => ['nullable'],
            'bank_name' => ['nullable', 'string', 'max:50'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'bank_account_holder' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'], // Maksimal 5MB
            'remove_avatar' => ['nullable', 'boolean'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email kantor wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
            'avatar.image' => 'Berkas foto profil harus berupa file gambar.',
            'avatar.mimes' => 'Format foto harus berupa JPG, PNG, atau WEBP.',
            'avatar.max' => 'Ukuran file foto maksimal adalah 5MB.',
            'current_password.current_password' => 'Kata sandi saat ini yang Anda masukkan tidak sesuai.',
            'password.min' => 'Kata sandi baru minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $oldValues = $user->toArray();

        // 2. Siapkan data biodata yang diizinkan untuk diperbarui secara mandiri
        // Pemrosesan tag divisi (maksimal 10 divisi dicantumkan sebagai nama tag)
        $departmentsInput = $request->input('departments', $request->input('department'));
        if (is_string($departmentsInput) && str_starts_with(trim($departmentsInput), '[') && str_ends_with(trim($departmentsInput), ']')) {
            $departmentsInput = json_decode($departmentsInput, true);
        }
        if (is_array($departmentsInput)) {
            $departmentsInput = array_slice(array_values(array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : '', $departmentsInput))), 0, 10);
        } else {
            $departmentsInput = is_string($departmentsInput) ? $departmentsInput : null;
        }

        // Perhatikan: 'role' sengaja TIDAK dimasukkan agar tidak dapat diubah oleh user sendiri.
        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_account_number' => $validated['bank_account_number'] ?? null,
            'bank_account_holder' => $validated['bank_account_holder'] ?? null,
        ];

        // Hanya Atasan, Direktur, dan Super Admin yang berwenang mengatur tag divisi
        if (($user->isDirektur() || $user->isSuperAdmin()) && ($request->has('departments') || $request->has('department'))) {
            $data['department'] = $departmentsInput ?: null;
        }

        // 3. Penanganan penghapusan foto profil
        if ($request->boolean('remove_avatar')) {
            if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
                Storage::disk('public')->delete($user->avatar);
            }
            $data['avatar'] = null;
        }

        // 4. Penanganan unggah berkas foto profil baru
        if ($request->hasFile('avatar')) {
            // Hapus file avatar lama jika ada dan tersimpan di storage lokal
            if ($user->avatar && ! str_starts_with($user->avatar, 'http')) {
                Storage::disk('public')->delete($user->avatar);
            }

            // Simpan foto baru ke folder 'avatars' di storage disk public
            $path = $request->file('avatar')->store('avatars', 'public');
            $data['avatar'] = $path;
        }

        // 5. Penanganan perubahan password baru jika diisi
        if (! empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        // 6. Simpan pembaruan data pengguna ke basis data
        $user->update($data);

        // 7. Catat pembaruan profil ke Audit Log untuk transparansi
        AuditLog::record(
            'PROFILE_UPDATED',
            $user,
            "Pengguna {$user->name} memperbarui biodata dan profil pribadinya.",
            $oldValues,
            $user->toArray()
        );

        // 8. Kembalikan ke halaman profil dengan pesan sukses
        return back()->with('success', 'Biodata dan foto profil Anda berhasil diperbarui.');
    }
}
