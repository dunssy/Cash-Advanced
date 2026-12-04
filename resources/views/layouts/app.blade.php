<!DOCTYPE html>
<html lang="id">
<head>
    @include('layouts.partials.head')
</head>
<body class="layout-fixed sidebar-expand-lg bg-body-tertiary">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[2000] focus:px-4 focus:py-2 focus:bg-[#050A1E] focus:text-white focus:rounded-lg focus:text-xs focus:font-bold">Langsung ke konten utama</a>
    <!--begin::App Wrapper-->
    <div class="app-wrapper">

        <!--begin::Header / Navbar Partition-->
        @include('layouts.partials.navbar')
        <!--end::Header / Navbar Partition-->

        <!--begin::Sidebar Partition-->
        @include('layouts.partials.sidebar')
        <!--end::Sidebar Partition-->

        <!--begin::App Main Content-->
        <main id="main-content" tabindex="-1" class="app-main">
            <!--begin::App Content Header (Breadcrumbs & Title)-->
            <div class="app-content-header pt-2.5 pb-1 no-print">
                <div class="container-fluid">
                    <div class="row align-items-center">
                        <div class="col-sm-6">
                            <h1 class="mb-0 fw-bold font-head" style="color: #050A1E; font-size: 1.25rem;">
                                @yield('page_title', View::yieldContent('title', 'Dashboard'))
                            </h1>
                        </div>
                        <div class="col-sm-6">
                            <ol class="breadcrumb float-sm-end mb-0 small">
                                <li class="breadcrumb-item">
                                    <a href="{{ route('dashboard') }}" class="text-decoration-none" style="color: #FF3C00;">
                                        <i class="bi bi-house-door me-1"></i>Beranda
                                    </a>
                                </li>
                                <li class="breadcrumb-item active" aria-current="page">@yield('title', 'Dashboard')</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
            <!--end::App Content Header-->

            <!--begin::App Content-->
            <div class="app-content pt-1 pb-20 sm:pb-5">
                <div class="container-fluid">
                    <!-- Flash Alerts Partition -->
                    @include('layouts.partials.alerts')

                    <!-- Page Main Content Slot -->
                    @yield('content')
                </div>
            </div>
            <!--end::App Content-->
        </main>
        <!--end::App Main Content-->

        <!--begin::Footer Partition-->
        @include('layouts.partials.footer')
        <!--end::Footer Partition-->

    </div>
    <!--end::App Wrapper-->

    <!--begin::Back to Top Button-->
    <button type="button" id="scroll-to-top-btn"
        aria-label="Kembali ke atas"
        title="Kembali ke atas"
        class="no-print fixed bottom-[calc(1.25rem+env(safe-area-inset-bottom))] right-5 z-[1040] w-11 h-11 rounded-full bg-[#FF3C00] hover:bg-[#e03500] text-white shadow-lg flex items-center justify-center transition-all duration-100 opacity-0 pointer-events-none translate-y-2 active:scale-95"
        style="border: none;">
        <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 19V5" />
            <path d="M5 12l7-7 7 7" />
        </svg>
    </button>
    <!--end::Back to Top Button-->

    <!--begin::Scripts Partition-->
    @include('layouts.partials.scripts')
    <!--end::Scripts Partition-->
    <script>
        (function () {
            const btn = document.getElementById('scroll-to-top-btn');
            if (!btn) return;
            const toggleVisibility = () => {
                const y = window.scrollY || document.documentElement.scrollTop || 0;
                if (y > 220) {
                    btn.classList.remove('opacity-0', 'pointer-events-none', 'translate-y-2');
                    btn.classList.add('opacity-100', 'translate-y-0');
                } else {
                    btn.classList.add('opacity-0', 'pointer-events-none', 'translate-y-2');
                    btn.classList.remove('opacity-100', 'translate-y-0');
                }
            };
            window.addEventListener('scroll', toggleVisibility, { passive: true });
            toggleVisibility();
            btn.addEventListener('click', () => {
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
            });
        })();

        (function () {
            const resultsEl = document.getElementById('live-search-results');
            if (!resultsEl) return;

            document.querySelectorAll('form[method="GET"] input[name="search"], form[method="get"] input[name="search"]').forEach((input) => {
                const form = input.closest('form');
                if (!form) return;

                let timer = null;
                let controller = null;

                input.addEventListener('input', () => {
                    clearTimeout(timer);
                    timer = setTimeout(async () => {
                        if (controller) controller.abort();
                        controller = new AbortController();

                        const params = new URLSearchParams(new FormData(form));
                        const action = form.getAttribute('action') || window.location.pathname;
                        const url = action + '?' + params.toString();

                        resultsEl.style.opacity = '0.6';
                        try {
                            const res = await fetch(url, {
                                signal: controller.signal,
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            if (!res.ok) return;
                            const html = await res.text();
                            const doc = new DOMParser().parseFromString(html, 'text/html');
                            const nextResults = doc.getElementById('live-search-results');
                            if (nextResults) {
                                resultsEl.innerHTML = nextResults.innerHTML;
                                window.history.replaceState({}, '', url);
                                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                                    window.lucide.createIcons();
                                }
                            }
                        } catch (err) {
                            if (err && err.name !== 'AbortError') {
                                console.error('Live search error:', err);
                            }
                        } finally {
                            resultsEl.style.opacity = '1';
                        }
                    }, 100);
                });
            });
        })();
    </script>
</body>
</html>
