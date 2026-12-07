@php
    $tenant = \App\Shared\Support\TenantContext::tenant();
    $defaultTheme = $tenant ? $tenant->defaultTheme() : config('his.ui.default_theme', 'light');
    $allowThemeToggle = $tenant ? $tenant->allowsUserThemeToggle() : config('his.ui.allow_user_theme_toggle', true);
    $tenantName = $tenant?->name ?? config('app.name');
    $tenantCode = $tenant?->code ?? 'GLOBAL';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Workspace') — {{ $tenantName }}</title>

    {{-- Anti-FOUC theme bootstrap: localStorage -> tenant default config -> system --}}
    <script>
        (function () {
            var allowToggle = @json($allowThemeToggle);
            var defaultTheme = @json($defaultTheme);
            var stored = allowToggle ? localStorage.getItem('his_theme') : null;
            var preferred = stored || defaultTheme;
            var isDark = preferred === 'dark' || (preferred === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', isDark);
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body
    x-data="hisShell({ defaultTheme: @js($defaultTheme), allowToggle: @js($allowThemeToggle) })"
    class="h-full bg-slate-50 font-sans text-slate-900 selection:bg-sky-500/20 dark:bg-[#0B1120] dark:text-slate-100"
>
<div class="flex min-h-full w-full overflow-x-clip">
    {{-- Mobile Off-Canvas Backdrop --}}
    <div
        x-show="mobileMenuOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        @click="mobileMenuOpen = false"
        class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
    ></div>

    {{-- Adaptive Sidebar --}}
    <aside
        :class="[
            sidebarCollapsed ? 'lg:w-20' : 'lg:w-64',
            mobileMenuOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
        ]"
        class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-slate-200/80 bg-white transition-all duration-200 dark:border-slate-800 dark:bg-slate-900/95 lg:static"
    >
        {{-- Brand Header --}}
        <div class="flex h-16 items-center justify-between border-b border-slate-200/70 px-4 dark:border-slate-800">
            <a href="{{ url('/') }}" class="flex items-center gap-3 overflow-hidden">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-cyan-400 text-white shadow-sm shadow-sky-500/30">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                    </svg>
                </div>
                <div x-show="!sidebarCollapsed" class="min-w-0">
                    <p class="truncate text-sm font-bold tracking-tight text-slate-900 dark:text-white">HIS + RME</p>
                    <p class="truncate font-mono text-[11px] text-sky-600 dark:text-cyan-400">{{ $tenantCode }}</p>
                </div>
            </a>

            <button
                type="button"
                @click="toggleSidebar()"
                class="hidden h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800 lg:flex"
                title="Ciutkan/Perlebar Sidebar"
            >
                <svg class="h-4 w-4 transition-transform" :class="sidebarCollapsed ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
                </svg>
            </button>
        </div>

        {{-- Role-Filtered Navigation --}}
        <nav class="flex-1 space-y-4 overflow-y-auto p-3 text-sm">
            @php
                $navSections = \App\Shared\Support\RoleNavigationBuilder::forUser(auth()->user());
            @endphp

            @foreach ($navSections as $section)
                <div class="space-y-1">
                    <p x-show="!sidebarCollapsed" class="px-3 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        {{ $section['group'] }}
                    </p>
                    @foreach ($section['items'] as $item)
                        <a
                            href="{{ $item['url'] }}"
                            @class([
                                'flex min-h-[42px] items-center justify-between gap-2 rounded-xl px-3 py-2 font-medium transition-colors duration-150',
                                'bg-sky-50 text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300' => $item['active'],
                                'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800/80 dark:hover:text-slate-100' => ! $item['active'],
                            ])
                        >
                            <span class="truncate">{{ $item['label'] }}</span>
                            @if ($item['badge'])
                                <span x-show="!sidebarCollapsed" class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                    {{ $item['badge'] }}
                                </span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>

        {{-- Footer Status --}}
        <div class="border-t border-slate-200/70 p-3 dark:border-slate-800">
            <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2 text-xs dark:bg-slate-800/60">
                <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"></span>
                <span x-show="!sidebarCollapsed" class="truncate text-slate-600 dark:text-slate-300">RLS Multi-Tenant Aktif</span>
            </div>
        </div>
    </aside>

    {{-- Main Column --}}
    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Sticky Glassmorphic Topbar --}}
        <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-slate-200/80 bg-white/85 px-4 backdrop-blur-md dark:border-slate-800 dark:bg-[#0B1120]/85 lg:px-6">
            <div class="flex items-center gap-3">
                <button
                    type="button"
                    @click="mobileMenuOpen = true"
                    class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800 lg:hidden"
                    aria-label="Buka menu navigasi"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                </button>
                <div class="min-w-0">
                    <h1 class="truncate text-sm font-semibold text-slate-900 dark:text-white">@yield('page_title', 'Workspace Utama')</h1>
                    <p class="hidden truncate text-xs text-slate-500 dark:text-slate-400 sm:block">{{ $tenantName }}</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                {{-- Command Palette Trigger (Ctrl+K) --}}
                <button
                    type="button"
                    @click="commandOpen = true; $nextTick(() => $refs.commandInput?.focus())"
                    class="flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs text-slate-500 transition-colors hover:border-sky-400 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:border-cyan-500 dark:hover:text-slate-100"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 105.64 5.64a7.5 7.5 0 0011.01 11.01z" />
                    </svg>
                    <span class="hidden sm:inline">Cari pasien / menu...</span>
                    <kbd class="hidden rounded border border-slate-300 bg-white px-1.5 py-0.5 font-mono text-[10px] dark:border-slate-700 dark:bg-slate-800 md:inline">Ctrl K</kbd>
                </button>

                {{-- Global Light / Dark Theme Toggle --}}
                @if ($allowThemeToggle)
                    <button
                        type="button"
                        @click="toggleTheme()"
                        data-testid="theme-toggle"
                        class="flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 transition-colors hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:bg-slate-900 dark:text-amber-300 dark:hover:border-cyan-500"
                        :title="theme === 'dark' ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'"
                        aria-label="Toggle tema terang atau gelap"
                    >
                        <svg x-show="theme !== 'dark'" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                        </svg>
                        <svg x-show="theme === 'dark'" x-cloak class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                        </svg>
                    </button>
                @endif
                @auth
                    <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-900">
                        <span class="hidden font-medium text-slate-800 dark:text-slate-100 sm:inline">{{ auth()->user()->name }}</span>
                        @if (auth()->user()->roles->isNotEmpty())
                            <span class="hidden rounded-md bg-sky-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300 md:inline">
                                {{ auth()->user()->roles->pluck('name')->implode(', ') }}
                            </span>
                        @endif
                        <form method="POST" action="{{ route('auth.logout') }}">
                            @csrf
                            <button type="submit" class="cursor-pointer font-medium text-rose-600 hover:underline dark:text-rose-400">Keluar</button>
                        </form>
                    </div>
                @else
                    <a href="{{ route('auth.login') }}" class="inline-flex h-10 items-center rounded-xl bg-sky-600 px-3.5 text-xs font-medium text-white hover:bg-sky-500 dark:bg-cyan-500 dark:text-slate-950">
                        Masuk
                    </a>
                @endauth
            </div>
        </header>

        {{-- Page Content (Full-Width Fluid & Responsive) --}}
        <main class="w-full flex-1 p-3 sm:p-4 lg:p-6">
            @if ($tenant && auth()->check())
                @php
                    $licenseBanner = app(\App\Shared\Services\LicenseService::class)->currentStatus();
                @endphp
                @if (! empty($licenseBanner['expiring_soon']))
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                        <p>
                            <span class="font-semibold">Peringatan Masa Berlaku Lisensi (H-{{ $licenseBanner['days_remaining'] }}):</span>
                            Lisensi RS berlaku hingga <span class="font-mono font-semibold">{{ $licenseBanner['valid_to'] }}</span>.
                            Segera perpanjang di <a href="{{ config('license.portal_url', 'https://yankep.or.id') }}" target="_blank" rel="noopener noreferrer" class="font-semibold underline">yankep.or.id</a> agar login tidak terhenti.
                        </p>
                        @if (auth()->user()?->hasRole('admin'))
                            <a href="{{ route('license.activate') }}" class="rounded-lg bg-amber-600 px-3 py-1 font-semibold text-white hover:bg-amber-500">
                                Perpanjang Lisensi
                            </a>
                        @endif
                    </div>
                @endif
            @endif
            @yield('content')
        </main>
    </div>
</div>

{{-- Global Command Palette (Ctrl+K) --}}
<div
    x-show="commandOpen"
    x-cloak
    class="fixed inset-0 z-50 flex items-start justify-center p-4 pt-20"
    role="dialog"
    aria-modal="true"
>
    <div @click="commandOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
    <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
        <div class="flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
            <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 105.64 5.64a7.5 7.5 0 0011.01 11.01z" />
            </svg>
            <input
                x-ref="commandInput"
                x-model="commandQuery"
                type="search"
                placeholder="Ketik No. RM, nama pasien, atau perintah modul..."
                class="w-full bg-transparent text-sm text-slate-900 placeholder-slate-400 focus:outline-none dark:text-white"
            >
            <kbd class="rounded border border-slate-300 px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:border-slate-700">ESC</kbd>
        </div>
        <div class="p-3 text-xs text-slate-500 dark:text-slate-400">
            Pencarian lintas modul (Pasien, Kunjungan, Resep, ICD-10/KFA) akan aktif penuh pada Sprint 2–3.
        </div>
    </div>
</div>

<x-ui.sweetalert />
</body>
</html>
