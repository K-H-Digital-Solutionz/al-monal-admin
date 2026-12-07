<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') · Al Monal</title>
    <script>
        (() => {
            const storageKey = 'al-monal-admin-theme';
            const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
            let preference;

            try {
                const saved = localStorage.getItem(storageKey);
                if (saved === 'dark' || saved === 'light') preference = saved;
            } catch {}

            const applyTheme = () => {
                const theme = preference ?? (systemTheme.matches ? 'dark' : 'light');
                document.documentElement.dataset.bsTheme = theme;
                document.getElementById('adminThemeToggle')?.setAttribute('aria-pressed', String(theme === 'dark'));
            };

            applyTheme();
            systemTheme.addEventListener('change', applyTheme);

            document.addEventListener('DOMContentLoaded', () => {
                const toggle = document.getElementById('adminThemeToggle');
                applyTheme();
                toggle.addEventListener('click', () => {
                    preference = document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark';
                    try { localStorage.setItem(storageKey, preference); } catch {}
                    applyTheme();
                });
            });
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="admin-body">
<a href="#main-content" class="visually-hidden-focusable admin-skip">Skip to content</a>
<div class="admin-shell">
    <aside class="admin-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="adminNavigation" aria-labelledby="adminBrand">
        <div class="admin-brand">
            <span class="admin-brand-mark"><x-admin.icon name="box-seam" /></span>
            <div id="adminBrand"><strong>Al Monal</strong><small>Dispatch workspace</small></div>
            <button class="btn-close d-lg-none ms-auto" type="button" data-bs-dismiss="offcanvas" data-bs-target="#adminNavigation" aria-label="Close navigation"></button>
        </div>
        @include('admin.partials.navigation')
    </aside>

    <div class="admin-workspace">
        <header class="admin-topbar">
            <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas"
                    data-bs-target="#adminNavigation" aria-controls="adminNavigation" aria-label="Open navigation">
                <x-admin.icon name="list" />
            </button>
            <span class="admin-location">@yield('title', 'Admin')</span>
            <div class="admin-account">
                <button id="adminThemeToggle" type="button" class="btn btn-sm btn-outline-secondary admin-theme-toggle"
                        aria-label="Dark mode" aria-pressed="false" title="Toggle dark mode">
                    <x-admin.icon name="moon-stars" />
                    <span class="d-none d-sm-inline">Dark mode</span>
                </button>
                <span class="admin-avatar" aria-hidden="true">{{ Str::upper(Str::substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="d-none d-sm-inline text-truncate">{{ auth()->user()->name }}</span>
            </div>
        </header>

        <main class="content-wrapper" id="main-content" tabindex="-1">
            @foreach(['success' => 'success', 'error' => 'danger'] as $key => $type)
                @if(session($key))
                    <div class="alert alert-{{ $type }} alert-dismissible fade show" role="{{ $key === 'error' ? 'alert' : 'status' }}">
                        {{ session($key) }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss message"></button>
                    </div>
                @endif
            @endforeach
            @foreach(['current_password', 'deletion'] as $deleteField)
                @error($deleteField)
                    <div class="alert alert-danger" role="alert">{{ $message }}</div>
                @enderror
            @endforeach
            @yield('content')
        </main>
    </div>
</div>
@stack('modals')
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
<script src="{{ asset('js/admin-select.js') }}?v={{ filemtime(public_path('js/admin-select.js')) }}" defer></script>
</body>
</html>
