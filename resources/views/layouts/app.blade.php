@php
    $tenant = \App\Shared\Support\TenantContext::tenant();
    $defaultTheme = $tenant ? $tenant->defaultTheme() : config('his.ui.default_theme', 'light');
    $allowThemeToggle = $tenant ? $tenant->allowsUserThemeToggle() : config('his.ui.allow_user_theme_toggle', true);
    $sidebarTone = $tenant ? $tenant->uiColorConfig()['sidebar_tone'] : 'light';
    $tenantName = $tenant?->name ?? config('app.name');
    $tenantCode = $tenant?->code ?? 'GLOBAL';

    /** @var \App\Modules\IAM\Models\User|null $authUser */
    $authUser = auth()->user();
    $authUser?->loadMissing('roles');
    $activeRoleCode = \App\Shared\Support\ActiveRoleContext::resolve($authUser);
    $activeRoleModel = \App\Shared\Support\ActiveRoleContext::resolveRole($authUser);
    $assignedRoles = $authUser ? $authUser->roles->sortBy('name')->values() : collect();
    $hasMultipleRoles = $assignedRoles->count() > 1;
    $accessibleTenants = $authUser ? app(\App\Modules\IAM\Services\TenantSwitcherService::class)->accessibleTenantsFor($authUser) : collect();
    $hasMultipleTenants = $accessibleTenants->count() > 1;
    $navSections = \App\Shared\Support\RoleNavigationBuilder::forUser($authUser, $activeRoleCode);
    $commandPaletteData = \App\Shared\Support\RoleNavigationBuilder::commandPaletteData($authUser, $activeRoleCode, $accessibleTenants->all());
    $licenseStatus = $tenant
        ? app(\App\Shared\Services\LicenseService::class)->currentStatus()
        : null;
    $licenseInvalid = is_array($licenseStatus) && empty($licenseStatus['valid']);
    $licenseAlertUrl = ($authUser && \App\Shared\Support\ActiveRoleContext::hasActiveRole($authUser, 'admin'))
        ? route('admin.master.settings.index', ['group' => 'system'])
        : route('license.activate');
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
    <x-ui.theme-palette :tenant="$tenant" />
</head>
<body
    x-data="hisShell({
        defaultTheme: @js($defaultTheme),
        allowToggle: @js($allowThemeToggle),
        commandData: @js($commandPaletteData),
        switchRoleUrl: @js($authUser ? route('auth.active-role.switch') : ''),
        switchTenantUrl: @js($authUser ? route('auth.tenant.switch') : ''),
    })"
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
        data-his-sidebar
        data-sidebar-tone="{{ $sidebarTone }}"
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

        {{-- Multi-Hospital Tenant Switcher (for staff linked to GlobalIdentity across >1 RS) --}}
        @if ($authUser && $hasMultipleTenants)
            <div class="relative border-b border-slate-200/70 p-3 dark:border-slate-800" @click.outside="tenantMenuOpen = false">
                <button
                    type="button"
                    @click="tenantMenuOpen = !tenantMenuOpen; roleMenuOpen = false"
                    data-testid="tenant-switcher"
                    class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border border-emerald-200/80 bg-emerald-50/70 px-3 py-2 text-left transition-colors hover:border-emerald-300 hover:bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:hover:border-emerald-400/50"
                    title="Rumah Sakit Aktif: {{ $tenantName }} (klik untuk pindah RS)"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-white dark:bg-emerald-500 dark:text-slate-950">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008zm0 3h.008v.008h-.008v-.008z" />
                            </svg>
                        </span>
                        <div x-show="!sidebarCollapsed" class="min-w-0">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">
                                Rumah Sakit ({{ $accessibleTenants->count() }})
                            </p>
                            <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">
                                {{ $tenantName }}
                            </p>
                        </div>
                    </div>
                    <svg
                        x-show="!sidebarCollapsed"
                        class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150"
                        :class="tenantMenuOpen ? 'rotate-180' : ''"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>

                <div
                    x-show="tenantMenuOpen"
                    x-cloak
                    x-transition.opacity.duration.120ms
                    class="absolute left-3 right-3 top-full z-40 mt-1.5 min-w-[230px] overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900"
                >
                    <p class="px-2.5 py-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        Beralih Rumah Sakit / Faskes
                    </p>
                    <div class="space-y-0.5">
                        @foreach ($accessibleTenants as $tenantOption)
                            <form method="POST" action="{{ route('auth.tenant.switch') }}">
                                @csrf
                                <input type="hidden" name="tenant_id" value="{{ $tenantOption['id'] }}">
                                <button
                                    type="submit"
                                    @disabled($tenantOption['current'])
                                    @class([
                                        'flex w-full items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-medium transition-colors',
                                        'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' => $tenantOption['current'],
                                        'cursor-pointer text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => ! $tenantOption['current'],
                                    ])
                                >
                                    <span class="min-w-0">
                                        <span class="block truncate">{{ $tenantOption['name'] }}</span>
                                        <span class="block font-mono text-[10px] text-slate-400 dark:text-slate-500">{{ $tenantOption['code'] }}</span>
                                    </span>
                                    @if ($tenantOption['current'])
                                        <span class="shrink-0 rounded bg-emerald-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">
                                            Aktif
                                        </span>
                                    @endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        {{-- Active Role Switcher --}}
        @if ($authUser && $activeRoleModel)
            <div class="relative border-b border-slate-200/70 p-3 dark:border-slate-800" @click.outside="roleMenuOpen = false">
                @if ($hasMultipleRoles)
                    <button
                        type="button"
                        @click="roleMenuOpen = !roleMenuOpen"
                        data-testid="active-role-switcher"
                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border border-sky-200/80 bg-sky-50/70 px-3 py-2 text-left transition-colors hover:border-sky-300 hover:bg-sky-50 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:hover:border-cyan-400/50"
                        title="Peran Aktif: {{ $activeRoleModel->name }} (klik untuk beralih)"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                </svg>
                            </span>
                            <div x-show="!sidebarCollapsed" class="min-w-0">
                                <p class="text-[10px] font-semibold uppercase tracking-wider text-sky-600 dark:text-cyan-400">
                                    Peran Aktif ({{ $assignedRoles->count() }})
                                </p>
                                <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">
                                    {{ $activeRoleModel->name }}
                                </p>
                            </div>
                        </div>
                        <svg
                            x-show="!sidebarCollapsed"
                            class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150"
                            :class="roleMenuOpen ? 'rotate-180' : ''"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                        </svg>
                    </button>

                    {{-- Role Switcher Dropdown --}}
                    <div
                        x-show="roleMenuOpen"
                        x-cloak
                        x-transition.opacity.duration.120ms
                        class="absolute left-3 right-3 top-full z-40 mt-1.5 min-w-[220px] overflow-hidden rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl dark:border-slate-700 dark:bg-slate-900"
                    >
                        <p class="px-2.5 py-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                            Pilih Peran Kerja
                        </p>
                        <div class="space-y-0.5">
                            @foreach ($assignedRoles as $roleOption)
                                @php $isCurrentRole = $roleOption->code === $activeRoleCode; @endphp
                                <form method="POST" action="{{ route('auth.active-role.switch') }}">
                                    @csrf
                                    <input type="hidden" name="role_code" value="{{ $roleOption->code }}">
                                    <button
                                        type="submit"
                                        @class([
                                            'flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-medium transition-colors',
                                            'bg-sky-50 text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300' => $isCurrentRole,
                                            'text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => ! $isCurrentRole,
                                        ])
                                    >
                                        <span class="truncate">{{ $roleOption->name }}</span>
                                        @if ($isCurrentRole)
                                            <span class="rounded bg-emerald-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                                Aktif
                                            </span>
                                        @else
                                            <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">
                                                {{ $roleOption->code }}
                                            </span>
                                        @endif
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div
                        class="flex items-center gap-2.5 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-2 dark:border-slate-800 dark:bg-slate-800/40"
                        title="Peran Aktif: {{ $activeRoleModel->name }}"
                    >
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-slate-200/80 text-slate-600 dark:bg-slate-700 dark:text-slate-200">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                            </svg>
                        </span>
                        <div x-show="!sidebarCollapsed" class="min-w-0">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Peran Aktif</p>
                            <p class="truncate text-xs font-semibold text-slate-800 dark:text-slate-100">{{ $activeRoleModel->name }}</p>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        {{-- Active-Role-Filtered Accordion Navigation --}}
        <nav class="flex-1 space-y-3 overflow-y-auto p-3 text-sm" aria-label="Navigasi Utama">
            @foreach ($navSections as $section)
                @php
                    $hasActiveItem = collect($section['items'])->contains('active', true);
                    $defaultExpanded = $hasActiveItem || $loop->count <= 2;
                @endphp
                <div x-data="{ open: @js($defaultExpanded) }" class="space-y-1">
                    <button
                        type="button"
                        x-show="!sidebarCollapsed"
                        @click="open = !open"
                        @class([
                            'flex w-full cursor-pointer items-center justify-between rounded-lg px-3 py-1.5 text-left text-[10px] font-semibold uppercase tracking-wider transition-colors hover:bg-slate-100 dark:hover:bg-slate-800/70',
                            'text-sky-600 dark:text-cyan-400' => $hasActiveItem,
                            'text-slate-400 hover:text-slate-600 dark:text-slate-500 dark:hover:text-slate-300' => ! $hasActiveItem,
                        ])
                        :aria-expanded="open.toString()"
                    >
                        <span class="truncate">{{ $section['group'] }}</span>
                        <span class="flex items-center gap-1.5">
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[9px] text-slate-500 tabular-nums dark:bg-slate-800 dark:text-slate-400">
                                {{ count($section['items']) }}
                            </span>
                            <svg
                                class="h-3.5 w-3.5 transition-transform duration-150"
                                :class="open ? 'rotate-180' : ''"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                            </svg>
                        </span>
                    </button>

                    <div x-show="open || sidebarCollapsed" x-cloak class="space-y-1">
                        @foreach ($section['items'] as $item)
                            <a
                                href="{{ $item['url'] }}"
                                title="{{ $item['label'] }}"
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
                @if ($licenseInvalid)
                    <a
                        href="{{ $licenseAlertUrl }}"
                        role="alert"
                        data-testid="navbar-license-alert"
                        title="{{ $licenseStatus['reason'] ?? 'Lisensi rumah sakit belum aktif atau tidak valid.' }}"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-rose-300 bg-rose-50 px-2.5 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-100 dark:border-rose-500/40 dark:bg-rose-500/15 dark:text-rose-200 dark:hover:bg-rose-500/25 sm:px-3"
                    >
                        <svg class="h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                        <span>Lisensi tidak aktif</span>
                    </a>
                @endif

                {{-- Command Palette Trigger (Ctrl+K) --}}
                <button
                    type="button"
                    @click="openCommandPalette()"
                    class="flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs text-slate-500 transition-colors hover:border-sky-400 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400 dark:hover:border-cyan-500 dark:hover:text-slate-100"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 105.64 5.64a7.5 7.5 0 0011.01 11.01z" />
                    </svg>
                    <span class="hidden sm:inline">Cari menu / ganti peran...</span>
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
                        <span class="hidden font-medium text-slate-800 dark:text-slate-100 sm:inline">{{ $authUser->name }}</span>
                        @if ($activeRoleModel)
                            <span class="hidden items-center gap-1 rounded-md bg-sky-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300 md:inline-flex">
                                <span>{{ $activeRoleModel->name }}</span>
                                @if ($hasMultipleRoles)
                                    <span class="rounded bg-sky-200/80 px-1 text-[9px] text-sky-800 dark:bg-cyan-500/25 dark:text-cyan-200">
                                        +{{ $assignedRoles->count() - 1 }}
                                    </span>
                                @endif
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
            @if ($tenant && auth()->check() && ! empty($licenseStatus['expiring_soon']))
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                    <p>
                        <span class="font-semibold">Peringatan Masa Berlaku Lisensi (H-{{ $licenseStatus['days_remaining'] }}):</span>
                        Lisensi RS berlaku hingga <span class="font-mono font-semibold">{{ $licenseStatus['valid_to'] }}</span>.
                        Segera perpanjang di <a href="{{ config('license.portal_url', 'https://yankep.or.id') }}" target="_blank" rel="noopener noreferrer" class="font-semibold underline">yankep.or.id</a> agar login tidak terhenti.
                    </p>
                    @if (\App\Shared\Support\ActiveRoleContext::hasActiveRole($authUser, 'admin'))
                        <a href="{{ route('admin.master.settings.index', ['group' => 'system']) }}" class="rounded-lg bg-amber-600 px-3 py-1 font-semibold text-white hover:bg-amber-500">
                            Perpanjang Lisensi
                        </a>
                    @endif
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

{{-- Hidden forms for switching role or hospital tenant from Command Palette --}}
@auth
    <form x-ref="roleSwitchForm" method="POST" action="{{ route('auth.active-role.switch') }}" class="hidden">
        @csrf
        <input x-ref="roleSwitchInput" type="hidden" name="role_code" value="">
    </form>
    <form x-ref="tenantSwitchForm" method="POST" action="{{ route('auth.tenant.switch') }}" class="hidden">
        @csrf
        <input x-ref="tenantSwitchInput" type="hidden" name="tenant_id" value="">
    </form>
@endauth

{{-- Global Command Palette (Ctrl+K) --}}
<div
    x-show="commandOpen"
    x-cloak
    class="fixed inset-0 z-50 flex items-start justify-center p-4 pt-20"
    role="dialog"
    aria-modal="true"
    aria-label="Pencarian Menu dan Ganti Peran"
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
                @keydown.arrow-down.prevent="moveCommandSelection(1)"
                @keydown.arrow-up.prevent="moveCommandSelection(-1)"
                @keydown.enter.prevent="executeCommandSelection()"
                type="search"
                placeholder="Cari menu peran aktif atau ketik nama peran untuk beralih..."
                class="w-full bg-transparent text-sm text-slate-900 placeholder-slate-400 focus:outline-none dark:text-white"
            >
            <kbd class="rounded border border-slate-300 px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:border-slate-700">ESC</kbd>
        </div>

        <div class="max-h-80 overflow-y-auto p-2 text-xs">
            {{-- Active Role Menus --}}
            <template x-if="filteredMenus.length > 0">
                <div class="mb-2">
                    <p class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        Menu Peran Aktif
                    </p>
                    <div class="space-y-0.5">
                        <template x-for="(item, idx) in filteredMenus" :key="item.url + item.label">
                            <a
                                :href="item.url"
                                @mouseenter="commandIndex = idx"
                                :class="commandIndex === idx ? 'bg-sky-50 text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800'"
                                class="flex items-center justify-between gap-2 rounded-xl px-3 py-2 font-medium transition-colors"
                            >
                                <div class="min-w-0">
                                    <p class="truncate" x-text="item.label"></p>
                                    <p class="truncate text-[10px] text-slate-400 dark:text-slate-500" x-text="item.group"></p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <template x-if="item.badge">
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400" x-text="item.badge"></span>
                                    </template>
                                    <template x-if="item.active">
                                        <span class="rounded bg-emerald-100 px-1.5 py-0.5 font-mono text-[10px] text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">Aktif</span>
                                    </template>
                                </div>
                            </a>
                        </template>
                    </div>
                </div>
            </template>

            {{-- Switchable Roles --}}
            <template x-if="filteredRoles.length > 0">
                <div>
                    <p class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        Beralih Peran Kerja
                    </p>
                    <div class="space-y-0.5">
                        <template x-for="(role, rIdx) in filteredRoles" :key="role.code">
                            <button
                                type="button"
                                @mouseenter="commandIndex = filteredMenus.length + rIdx"
                                @click="submitRoleSwitch(role.code)"
                                :class="commandIndex === (filteredMenus.length + rIdx) ? 'bg-sky-50 text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800'"
                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl px-3 py-2 text-left font-medium transition-colors"
                            >
                                <span class="truncate" x-text="'Beralih ke ' + role.name"></span>
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400" x-text="role.code"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </template>

            {{-- Switchable Hospital Tenants --}}
            <template x-if="filteredTenants.length > 0">
                <div class="mt-2">
                    <p class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        Beralih Rumah Sakit / Faskes
                    </p>
                    <div class="space-y-0.5">
                        <template x-for="(tenant, tIdx) in filteredTenants" :key="tenant.id">
                            <button
                                type="button"
                                @mouseenter="commandIndex = filteredMenus.length + filteredRoles.length + tIdx"
                                @click="submitTenantSwitch(tenant.id)"
                                :class="commandIndex === (filteredMenus.length + filteredRoles.length + tIdx) ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800'"
                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl px-3 py-2 text-left font-medium transition-colors"
                            >
                                <span class="truncate" x-text="'Pindah ke ' + tenant.name"></span>
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400" x-text="tenant.code"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </template>

            <template x-if="flatCommandItems.length === 0">
                <div class="px-3 py-6 text-center text-slate-500 dark:text-slate-400">
                    Tidak ada menu atau peran yang cocok dengan "<span class="font-semibold" x-text="commandQuery"></span>".
                </div>
            </template>
        </div>

        <div class="flex items-center justify-between border-t border-slate-200/70 bg-slate-50 px-4 py-2 text-[11px] text-slate-500 dark:border-slate-800 dark:bg-slate-900/80 dark:text-slate-400">
            <span>Gunakan ↑↓ untuk memilih, Enter untuk membuka</span>
            <span class="font-mono">Ctrl + K</span>
        </div>
    </div>
</div>

<x-ui.sweetalert />
</body>
</html>
