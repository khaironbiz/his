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
    <title>Masuk — {{ $tenantName }}</title>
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
    x-data="hisShell({ defaultTheme: @js($defaultTheme), allowToggle: @js($allowThemeToggle) })"
    class="flex min-h-full items-center justify-center bg-slate-50 p-4 font-sans text-slate-900 dark:bg-[#0B1120] dark:text-slate-100"
>
    @if ($allowThemeToggle)
        <button
            type="button"
            @click="toggleTheme()"
            data-testid="theme-toggle"
            class="fixed top-4 right-4 flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-xs hover:border-sky-400 dark:border-slate-700 dark:bg-slate-900 dark:text-amber-300"
            aria-label="Toggle tema"
        >
            <svg x-show="theme !== 'dark'" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
            </svg>
            <svg x-show="theme === 'dark'" x-cloak class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
            </svg>
        </button>
    @endif

    <div class="w-full max-w-md space-y-6">
        <div class="text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500 to-cyan-400 text-white shadow-lg shadow-sky-500/25">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
            </div>
            <h1 class="mt-4 text-xl font-bold tracking-tight text-slate-900 dark:text-white">{{ $tenantName }}</h1>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                Autentikasi Staf RS • <span class="font-mono text-sky-600 dark:text-cyan-400">{{ $tenantCode }}</span>
            </p>
        </div>

        <x-ui.card>
            @if (session('status'))
                <div class="mb-4 rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-800 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-200">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('auth.login.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="username" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Username</label>
                    <input
                        id="username"
                        name="username"
                        type="text"
                        value="{{ old('username') }}"
                        required
                        autofocus
                        autocomplete="username"
                        placeholder="mis. dr.andi"
                        class="mt-1.5 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div>
                    <label for="pin" class="block text-xs font-medium text-slate-700 dark:text-slate-300">PIN (Minimal 6 Digit)</label>
                    <input
                        id="pin"
                        name="pin"
                        type="password"
                        inputmode="numeric"
                        pattern="[0-9]{6,12}"
                        required
                        autocomplete="current-password"
                        placeholder="••••••"
                        class="mt-1.5 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 font-mono text-sm tracking-widest text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div>
                    <label for="otp" class="block text-xs font-medium text-slate-700 dark:text-slate-300">OTP Google Authenticator (6 Digit)</label>
                    <input
                        id="otp"
                        name="otp"
                        type="text"
                        inputmode="numeric"
                        maxlength="6"
                        pattern="[0-9]{6}"
                        required
                        autocomplete="one-time-code"
                        placeholder="000000"
                        class="mt-1.5 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3.5 font-mono text-base tracking-[0.35em] tabular-nums text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <x-ui.button type="submit" variant="primary" class="w-full">
                    Masuk ke Sistem
                </x-ui.button>
            </form>
        </x-ui.card>

        @if (app()->isLocal())
            <x-ui.card title="Dev Quick Login (1-Klik per Role)" subtitle="Hanya aktif di APP_ENV=local — otomatis nonaktif di produksi">
                @php
                    $quickRoles = [
                        ['code' => 'admission', 'label' => 'Admisi (Pendaftaran)', 'color' => 'border-sky-300 text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10'],
                        ['code' => 'admin', 'label' => 'Admin RS (IAM)', 'color' => 'border-slate-300 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800'],
                        ['code' => 'dokter', 'label' => 'Dokter (CPPT SOAP)', 'color' => 'border-emerald-300 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300 dark:hover:bg-emerald-500/10'],
                        ['code' => 'perawat', 'label' => 'Perawat (Observasi)', 'color' => 'border-teal-300 text-teal-700 hover:bg-teal-50 dark:border-teal-500/40 dark:text-teal-300 dark:hover:bg-teal-500/10'],
                        ['code' => 'apoteker', 'label' => 'Apoteker (Farmasi)', 'color' => 'border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300 dark:hover:bg-rose-500/10'],
                        ['code' => 'gudang_farmasi', 'label' => 'Gudang Farmasi', 'color' => 'border-cyan-300 text-cyan-700 hover:bg-cyan-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10'],
                        ['code' => 'pengadaan', 'label' => 'Pengadaan (PO/SP)', 'color' => 'border-violet-300 text-violet-700 hover:bg-violet-50 dark:border-violet-500/40 dark:text-violet-300 dark:hover:bg-violet-500/10'],
                        ['code' => 'gudang_umum', 'label' => 'Gudang Umum', 'color' => 'border-slate-300 text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-800'],
                        ['code' => 'gudang_gizi', 'label' => 'Gudang Gizi', 'color' => 'border-lime-300 text-lime-700 hover:bg-lime-50 dark:border-lime-500/40 dark:text-lime-300 dark:hover:bg-lime-500/10'],
                        ['code' => 'kasir', 'label' => 'Kasir (Billing)', 'color' => 'border-amber-300 text-amber-700 hover:bg-amber-50 dark:border-amber-500/40 dark:text-amber-300 dark:hover:bg-amber-500/10'],
                        ['code' => 'akuntansi', 'label' => 'Akuntansi (ERP)', 'color' => 'border-indigo-300 text-indigo-700 hover:bg-indigo-50 dark:border-indigo-500/40 dark:text-indigo-300 dark:hover:bg-indigo-500/10'],
                    ];
                @endphp
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($quickRoles as $qr)
                        <form method="POST" action="{{ route('auth.dev.quick-login') }}">
                            @csrf
                            <input type="hidden" name="role" value="{{ $qr['code'] }}">
                            <button
                                type="submit"
                                class="flex min-h-[40px] w-full cursor-pointer items-center justify-center rounded-xl border px-2.5 py-2 text-xs font-medium transition-colors {{ $qr['color'] }}"
                            >
                                {{ $qr['label'] }}
                            </button>
                        </form>
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        <p class="text-center text-[11px] text-slate-500 dark:text-slate-400">
            Dilindungi 3-Faktor (Username + PIN + Google Authenticator) &amp; Audit Trail UU PDP.
        </p>
    </div>

    <x-ui.sweetalert />
</body>
</html>
