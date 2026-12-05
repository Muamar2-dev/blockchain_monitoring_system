<!DOCTYPE html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Blockchain Intelligence & Monitoring')</title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('bcm_theme');
                var theme = (saved === 'dark' || saved === 'light') ? saved : 'dark';
                document.documentElement.setAttribute('data-bs-theme', theme);
                if (localStorage.getItem('bcm_sidebar_collapsed') === '1') {
                    document.documentElement.classList.add('bcm-sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}" rel="stylesheet">
</head>
<body>
<div id="bcmLoadingBar" class="bcm-loading-bar" aria-hidden="true"></div>

<div class="bcm-shell">
    {{-- Desktop Collapsible Sidebar --}}
    <aside class="bcm-sidebar" aria-label="Navigasi Utama">
        <a class="bcm-sidebar-brand" href="{{ route('dashboard') }}">
            <span class="bcm-brand-mark" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16"><path d="M8.186 1.113a.5.5 0 0 0-.372 0L1.846 3.5l2.404.961L10.404 2zm3.564 1.426L5.596 5 8 5.961 14.154 3.5zm3.25 1.7-6.5 2.6v7.922l6.5-2.6V4.24zM7.5 14.762V6.838L1 4.239v7.923zM7.443.184a1.5 1.5 0 0 1 1.114 0l7.129 2.852A.5.5 0 0 1 16 3.5v8.662a1 1 0 0 1-.629.928l-7.185 2.874a.5.5 0 0 1-.372 0L.63 13.09a1 1 0 0 1-.63-.928V3.5a.5.5 0 0 1 .314-.464z"/></svg>
            </span>
            <span class="bcm-brand-text">ChainPulse</span>
        </a>

        <nav class="bcm-sidebar-nav">
            @include('layouts.partials.nav-items')
        </nav>

        <div class="bcm-sidebar-footer">
            <div class="bcm-sidebar-footer-text d-flex align-items-center justify-content-between">
                <span>Multi-Chain Intel</span>
                <span class="badge bcm-badge-symbol">v2.0</span>
            </div>
        </div>
    </aside>

    {{-- Mobile Offcanvas Drawer --}}
    <div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel" style="width: 264px;">
        <div class="offcanvas-header border-bottom">
            <a class="d-flex align-items-center gap-2 text-decoration-none fw-bold" id="mobileSidebarLabel" href="{{ route('dashboard') }}" style="color: var(--bcm-text-primary);">
                <span class="bcm-brand-mark" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16"><path d="M8.186 1.113a.5.5 0 0 0-.372 0L1.846 3.5l2.404.961L10.404 2zm3.564 1.426L5.596 5 8 5.961 14.154 3.5zm3.25 1.7-6.5 2.6v7.922l6.5-2.6V4.24zM7.5 14.762V6.838L1 4.239v7.923zM7.443.184a1.5 1.5 0 0 1 1.114 0l7.129 2.852A.5.5 0 0 1 16 3.5v8.662a1 1 0 0 1-.629.928l-7.185 2.874a.5.5 0 0 1-.372 0L.63 13.09a1 1 0 0 1-.63-.928V3.5a.5.5 0 0 1 .314-.464z"/></svg>
                </span>
                <span>ChainPulse</span>
            </a>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Tutup Menu"></button>
        </div>
        <div class="offcanvas-body p-2">
            @include('layouts.partials.nav-items')
        </div>
    </div>

    <div class="bcm-main-wrap">
        {{-- Compact Structured Topbar --}}
        <header class="bcm-topbar">
            <div class="d-flex align-items-center gap-2 min-width-0">
                <button
                    type="button"
                    id="sidebarToggle"
                    class="bcm-icon-btn d-none d-lg-inline-flex"
                    aria-label="Collapse atau Expand Sidebar"
                    aria-expanded="true"
                    title="Toggle Sidebar"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M14 2a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM2 1a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V3a2 2 0 0 0-2-2z"/><path d="M3 4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/></svg>
                </button>
                <button
                    type="button"
                    class="bcm-icon-btn d-inline-flex d-lg-none"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#mobileSidebar"
                    aria-controls="mobileSidebar"
                    aria-label="Buka Menu Navigasi"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M2.5 12a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5"/></svg>
                </button>

                <div class="text-truncate">
                    <span class="fw-semibold small">@yield('page_title', 'Blockchain Intelligence')</span>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <button
                    type="button"
                    id="themeToggle"
                    class="bcm-theme-toggle"
                    aria-label="Toggle Light/Dark Theme"
                    aria-pressed="true"
                >
                    <span id="themeToggleIcon" aria-hidden="true"></span>
                    <span id="themeToggleLabel" class="d-none d-sm-inline">Light</span>
                </button>

                @auth
                    <div class="d-none d-md-flex align-items-center gap-1 small px-2 py-1 rounded border" style="border-color: var(--bcm-border-color) !important;">
                        <span class="fw-medium">{{ auth()->user()->name }}</span>
                        <span class="badge bcm-badge-symbol text-uppercase" style="font-size: 0.65rem;">{{ auth()->user()->role }}</span>
                    </div>
                    <form action="{{ route('logout') }}" method="POST" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm">Logout</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-secondary btn-sm">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm">Register</a>
                @endauth
            </div>
        </header>

        <main class="bcm-content">
            @yield('content')
        </main>

        <footer class="bcm-footer text-center">
            ChainPulse &mdash; Multi-Chain Blockchain Intelligence &amp; Monitoring System
        </footer>
    </div>
</div>

<div id="bcmToastContainer" class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
    @if(session('success'))
        <div class="toast bcm-auto-toast" role="status" aria-live="polite" aria-atomic="true">
            <div class="toast-header">
                <span class="badge bcm-badge-success me-2">&bull;</span>
                <strong class="me-auto small">Berhasil</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Tutup"></button>
            </div>
            <div class="toast-body small">{{ session('success') }}</div>
        </div>
    @endif
    @if(session('error'))
        <div class="toast bcm-auto-toast" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header">
                <span class="badge bcm-badge-failed me-2">&bull;</span>
                <strong class="me-auto small">Terjadi Kesalahan</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Tutup"></button>
            </div>
            <div class="toast-body small">{{ session('error') }}</div>
        </div>
    @endif
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/ui.js') }}"></script>
</body>
</html>
