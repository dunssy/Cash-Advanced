<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistem Cash Advance & Settlement PT Technodrives</title>
    

    {{-- fav-icon --}}
    <link rel="icon" type="image/png" sizes="56x56" href="{{ asset('assets/favicon/icon.png') }}">

    <!-- Google Fonts: Poppins (Headings/Buttons/Numbers) & Fira Sans (Body/Forms) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="{{ asset('assets/js/login-config.js') }}"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="{{ asset('assets/css/login.css') }}">
    @notifyCss
    <style>
        .notify > .fixed.inset-0 { z-index: 1090 !important; }
    </style>
    <!-- Dedicated Load Loader Stylesheet -->
    @once('app-loader-css')
    <link rel="stylesheet" href="{{ asset('assets/css/loader.css') }}">
    @endonce
</head>
<body class="min-h-[100dvh] flex items-center justify-center p-4 antialiased selection:bg-brand selection:text-white relative">
    
    <div class="max-w-md w-full my-6">
        <!-- Logo and Header -->
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center mb-2">
                <img src="{{ asset('assets/images/logo.png') }}" alt="PT Technodrives Logo" class="h-11 w-auto object-contain">
            </div>
            <p class="text-xs text-slate-300 font-medium">Sistem Cash Advance & Settlement</p>
        </div>

        <!-- Login Card -->
        <div class="bg-white rounded-[15px] shadow-md p-4 sm:p-8 border border-cardborder">
            <div class="mb-5 pb-3 border-b border-slate-100">
                <h1 class="text-base font-heading font-bold text-navy">Masuk ke Akun</h1>
            </div>

            @include('layouts.partials.alerts')

            <form id="login-form" action="{{ route('login') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="block text-xs font-semibold text-navy mb-1.5 font-heading">Email Kantor</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-bodygrey pointer-events-none">
                            <i data-lucide="mail" class="w-4 h-4"></i>
                        </span>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
                            class="w-full input-brand"
                            placeholder="nama@technodrives.co.id">
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-navy mb-1.5 font-heading">Password</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-bodygrey pointer-events-none">
                            <i data-lucide="lock" class="w-4 h-4"></i>
                        </span>
                        <input id="password" type="password" name="password" value="" required autocomplete="current-password"
                            class="w-full input-brand"
                            placeholder="••••••••">
                    </div>
                </div>

                <div class="flex items-center text-xs text-bodygrey pt-1">
                    <label class="flex items-center space-x-2.5 cursor-pointer select-none min-h-[44px] py-1">
                        <input type="checkbox" name="remember" class="w-4 h-4 rounded text-brand focus:ring-brand border-slate-300">
                        <span class="text-navy">Ingat saya</span>
                    </label>
                </div>

                <button id="btn-login-submit" type="submit" class="w-full btn-brand mt-2 cursor-pointer transition-all duration-200">
                    <span id="btn-icon">
                        <i data-lucide="log-in" class="w-4 h-4"></i>
                    </span>
                    <span id="btn-text">Masuk ke Sistem</span>
                </button>
            </form>

            @if((string) \App\Models\SystemSetting::get('google_oauth_enabled', '1') === '1')
            <!-- Pemisah & Tombol Login Google (Tampilan Testing UI) -->
            <div class="relative my-4">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-slate-200"></div>
                </div>
                <div class="relative flex justify-center text-xs">
                    <span class="bg-white px-3 text-slate-600 font-heading font-medium">atau</span>
                </div>
            </div>

            <a href="{{ route('auth.google') }}" id="btn-google-sso"
                class="w-full py-2.5 px-4 bg-white hover:bg-slate-50 text-navy border border-slate-300 hover:border-slate-400 rounded-xl font-heading font-semibold text-xs flex items-center justify-center gap-2.5 shadow-sm transition-all duration-150 cursor-pointer active:scale-[0.99] no-underline">
                <svg class="w-4 h-4 flex-shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/>
                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"/>
                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"/>
                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"/>
                </svg>
                <span>Masuk dengan Google</span>
            </a>
            @endif
            <p class="mt-4 text-center text-xs text-bodygrey">
                Kendala akses akun? Hubungi Administrator IT.
            </p>
        </div>

        <div class="text-center mt-5 text-xs text-slate-600 font-normal">
            &copy; 2026 PT Technodrives Indonesia
        </div>
    </div>

    @notifyJs
    <script src="{{ asset('assets/js/login.js') }}"></script>
    <!-- Dedicated Load Loader Script -->
    @include('components.loader', ['showOnLoad' => false, 'isJustLoggedIn' => false])
</body>
</html>
