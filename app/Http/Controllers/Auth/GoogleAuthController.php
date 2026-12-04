<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    // Arahkan pengguna ke halaman login Google
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->redirect();
    }

    // Tangkap data balikan dari Google
    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();

            // Cek apakah email pengguna sudah terdaftar di sistem (Whitelist)
            $user = User::where('email', $googleUser->getEmail())->first();

            if (! $user) {
                return redirect()->route('login')->withErrors([
                    'email' => 'Akun Google Anda belum terdaftar di sistem Cash Advance.',
                ]);
            }

            // Jika ada, simpan google_id nya jika sebelumnya belum terisi
            if (empty($user->google_id)) {
                $user->update([
                    'google_id' => $googleUser->getId(),
                ]);
            }

            // Login-kan user ke sistem Laravel
            Auth::login($user);

            return redirect()->intended('/dashboard');

        } catch (\Exception $e) {
            return redirect()->route('login')->withErrors([
                'email' => 'Terjadi kesalahan saat login via Google. Silakan coba lagi.',
            ]);
        }
    }
}
