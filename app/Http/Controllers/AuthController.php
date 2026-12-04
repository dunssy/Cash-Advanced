<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;

/**
 * Class AuthController
 *
 * Mengelola seluruh proses autentikasi pengguna pada sistem Cash Advance & Settlement PT Technodrive.
 * Mencakup alur tampilan login standar, otentikasi kredensial (email & password),
 * fitur pengalihan cepat akun demo (Quick Login) untuk pengujian peran (role-switching),
 * serta proses logout yang aman disertai pencatatan Audit Log otomatis.
 */
class AuthController extends Controller
{
    /**
     * Menampilkan halaman login sistem.
     *
     * Jika pengguna sudah dalam keadaan terautentikasi (logged-in), maka akan langsung dialihkan
     * ke halaman dashboard utama.
     */
    public function showLogin(): View|RedirectResponse
    {
        // 1. Cek status sesi autentikasi pengguna
        // Jika sudah login, langsung arahkan ke dashboard aplikasi
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        // 2. Tampilkan antarmuka login
        return view('auth.login');
    }

    /**
     * Memproses otentikasi login pengguna menggunakan email dan password.
     *
     * Alur kerja:
     * 1. Melakukan validasi input form (email dan password wajib diisi).
     * 2. Mencoba mencocokkan kredensial dengan guard autentikasi Laravel.
     * 3. Jika berhasil, lakukan regenerasi ID sesi untuk mencegah serangan Session Fixation.
     * 4. Catat aktivitas login ke dalam tabel AuditLog sebagai jejak kepatuhan sistem.
     * 5. Alihkan pengguna ke rute yang sebelumnya dituju (intended) atau dashboard default.
     * 6. Jika gagal, kembalikan ke halaman login disertai pesan error spesifik.
     *
     * @param  Request  $request  Objek HTTP Request yang memuat kredensial pengguna.
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $user = Auth::user();

            if (! $user->is_active) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Akun Anda telah dinonaktifkan. Hubungi Administrator IT.',
                ])->onlyInput('email');
            }

            // Regenerasi sesi untuk mencegah Session Fixation Attack
            $request->session()->regenerate();

            AuditLog::record('LOGIN', $user, "User {$user->name} ({$user->role}) berhasil login.");

            return redirect()->intended(route('dashboard'))
                ->with('success', "Selamat datang kembali, {$user->name}!")
                ->with('login_loader', true);
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    /**
     * Memproses penghentian sesi login pengguna (Logout).
     *
     * Alur kerja:
     * 1. Mencatat aktivitas logout pengguna ke tabel AuditLog.
     * 2. Menghapus sesi autentikasi pengguna aktif.
     * 3. Melakukan invalidasi sesi dan regenerasi token proteksi CSRF.
     * 4. Mengarahkan kembali ke halaman login utama dengan pesan konfirmasi.
     *
     * @param  Request  $request  Objek HTTP Request sesi aktif saat ini.
     */
    public function logout(Request $request): RedirectResponse
    {
        // 1. Ambil data user yang sedang aktif dan catat peristiwa logout ke Audit Log
        $user = Auth::user();
        if ($user instanceof User) {
            AuditLog::record('LOGOUT', $user, "User {$user->name} telah logout.");
        }

        // 2. Bersihkan status autentikasi guard
        Auth::logout();

        // 3. Batalkan validitas sesi dan buat ulang token CSRF
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // 4. Alihkan pengguna kembali ke form login
        return redirect()->route('login')->with('info', 'Anda telah berhasil logout.');
    }

    /**
     * Mengarahkan pengguna ke halaman otentikasi Google OAuth.
     */
    public function redirectToGoogle(): RedirectResponse
    {
        if ((string) SystemSetting::get('google_oauth_enabled', '1') !== '1') {
            return redirect()->route('login')->withErrors([
                'email' => 'Login menggunakan Google sedang dinonaktifkan oleh Super Admin.',
            ]);
        }

        $this->applyDynamicGoogleConfig();

        if (empty(config('services.google.client_id')) || empty(config('services.google.client_secret'))) {
            return redirect()->route('login')->withErrors([
                'email' => 'Konfigurasi Google OAuth belum diatur oleh Super Admin maupun di berkas .env.',
            ]);
        }

        return Socialite::driver('google')->redirect();
    }

    /**
     * Menangani callback dari Google OAuth dengan validasi Whitelist database.
     */
    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        if ((string) SystemSetting::get('google_oauth_enabled', '1') !== '1') {
            return redirect()->route('login')->withErrors([
                'email' => 'Login menggunakan Google sedang dinonaktifkan oleh Super Admin.',
            ]);
        }

        $this->applyDynamicGoogleConfig();

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            return redirect()->route('login')->withErrors([
                'email' => 'Autentikasi Google gagal atau dibatalkan. Silakan coba lagi.',
            ]);
        }

        $googleId = $googleUser->getId();
        $email = $googleUser->getEmail();

        $user = User::where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => "Akses ditolak: Email Google ({$email}) belum terdaftar pada whitelist sistem. Hubungi Super Admin.",
            ]);
        }

        if (! $user->is_active) {
            return redirect()->route('login')->withErrors([
                'email' => 'Akses ditolak: Akun Anda berstatus nonaktif. Hubungi Super Admin.',
            ]);
        }

        // Simpan / sinkronkan google_id dari tabel users
        if ($user->google_id !== $googleId) {
            $user->update(['google_id' => $googleId]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        AuditLog::record('LOGIN_GOOGLE', $user, "User {$user->name} ({$user->role}) berhasil login via Google OAuth.");

        return redirect()->intended(route('dashboard'))
            ->with('success', "Selamat datang kembali, {$user->name}!")
            ->with('login_loader', true);
    }

    private function applyDynamicGoogleConfig(): void
    {
        $clientId = SystemSetting::get('google_oauth_client_id') ?: config('services.google.client_id');
        $clientSecret = SystemSetting::get('google_oauth_client_secret') ?: config('services.google.client_secret');
        $redirectUri = SystemSetting::get('google_oauth_redirect_uri') ?: config('services.google.redirect');

        config([
            'services.google.client_id' => $clientId,
            'services.google.client_secret' => $clientSecret,
            'services.google.redirect' => $redirectUri,
        ]);
    }
}
