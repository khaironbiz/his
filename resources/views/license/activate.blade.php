@extends('layouts.app')

@section('title', 'Lisensi Resmi yankep.or.id')
@section('page_title', 'Aktivasi & Status Lisensi — yankep.or.id')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        {{-- Status Lisensi & Pendaftaran Resmi --}}
        <div class="space-y-5 lg:col-span-6">
            <x-ui.card title="Status Lisensi Rumah Sakit" subtitle="Aplikasi dapat dikembangkan secara terbuka dengan izin resmi melalui License Key dari yankep.or.id">
                <div class="space-y-4">
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60">
                        <div>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Status Verifikasi Kriptografi (Ed25519)</p>
                            <p class="mt-1 text-sm font-semibold text-slate-900 dark:text-white">
                                {{ $status['valid'] ? 'Lisensi Aktif & Sah' : 'Belum Berlisensi / Tidak Valid' }}
                            </p>
                        </div>
                        <x-ui.badge :variant="$status['valid'] ? 'verified' : 'critical'">
                            {{ $status['valid'] ? 'VERIFIED' : 'REQUIRED' }}
                        </x-ui.badge>
                    </div>

                    @if (! $status['valid'] && $status['reason'])
                        <x-ui.alert-clinical level="warning" title="Izin Lisensi Diperlukan">
                            {{ $status['reason'] }}
                        </x-ui.alert-clinical>
                    @endif

                    @if (! empty($status['expiring_soon']))
                        <x-ui.alert-clinical level="warning" title="Masa Berlaku Lisensi Segera Habis (H-{{ $status['days_remaining'] }})">
                            Lisensi RS akan berakhir pada <span class="font-mono font-semibold">{{ $status['valid_to'] }}</span>.
                            Segera perpanjang di yankep.or.id agar seluruh user tetap dapat login tanpa gangguan pelayanan.
                        </x-ui.alert-clinical>
                    @endif

                    @if (! empty($status['sync_error']))
                        <x-ui.alert-clinical level="warning" title="Mode Grace Period Redis (24 Jam)">
                            Sinkronisasi terakhir ke server lisensi gagal: {{ $status['sync_error'] }}.
                            Operasional tetap berjalan menggunakan cache Redis hingga {{ $status['expires_cache_at'] ?? '-' }}.
                        </x-ui.alert-clinical>
                    @endif

                    @if (! empty($status['over_quota']))
                        <x-ui.alert-clinical level="critical" title="Kuota User Melebihi Lisensi">
                            Jumlah user aktif ({{ $status['active_users'] }}) melebihi batas lisensi ({{ $status['max_users'] }}).
                            Penambahan user baru dikunci sementara hingga kuota disesuaikan atau lisensi di-upgrade di yankep.or.id.
                        </x-ui.alert-clinical>
                    @endif

                    @if ($status['payload'])
                        <dl class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200/80 p-4 text-xs dark:border-slate-800">
                            <div>
                                <dt class="text-slate-400">License</dt>
                                <dd class="mt-0.5 font-mono font-semibold text-sky-600 dark:text-cyan-400">{{ $status['license'] ?? $status['key_preview'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Tenant Name</dt>
                                <dd class="mt-0.5 font-semibold">{{ $status['tenant_name'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Tenant Code</dt>
                                <dd class="mt-0.5 font-mono">{{ $status['tenant_code'] ?? '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Valid To</dt>
                                <dd class="mt-0.5 font-mono tabular-nums {{ ! empty($status['expired']) ? 'font-semibold text-rose-600 dark:text-rose-400' : '' }}">
                                    {{ $status['valid_to'] ?? 'Selamanya' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Current User / Max User</dt>
                                <dd class="mt-0.5 font-mono font-semibold tabular-nums {{ ! empty($status['over_quota']) ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                    {{ $status['current_user'] ?? $status['active_users'] ?? 0 }} / {{ $status['max_user'] ?? $status['max_users'] ?? 'Unlimited' }}
                                    @if (($status['remaining_seats'] ?? null) !== null)
                                        <span class="font-sans font-normal text-slate-500 dark:text-slate-400">(sisa {{ $status['remaining_seats'] }})</span>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-400">Sinkronisasi Redis (TTL 24 Jam)</dt>
                                <dd class="mt-0.5 font-mono tabular-nums text-slate-600 dark:text-slate-300">{{ $status['synced_at'] ?? '-' }}</dd>
                            </div>
                            <div class="col-span-2">
                                <dt class="text-slate-400">Instance Fingerprint</dt>
                                <dd class="mt-0.5 font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $status['instance_id'] ?? '-' }}</dd>
                            </div>
                        </dl>
                    @endif

                    <div class="rounded-xl border border-sky-200/80 bg-sky-50/70 p-4 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200">
                        <p class="font-semibold">Cara Mendapatkan License Key Resmi:</p>
                        <p class="mt-1">
                            License Key hanya diterbitkan secara resmi melalui website pemilik di
                            <a href="{{ $portalUrl }}" target="_blank" rel="noopener noreferrer" class="font-mono font-bold underline">{{ $portalUrl }}</a>.
                            Silakan mendaftar di portal tersebut untuk mendapatkan izin &amp; key rumah sakit Anda.
                        </p>
                        <div class="mt-3">
                            <a
                                href="{{ $portalUrl }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-[40px] items-center gap-2 rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-500 dark:bg-cyan-500 dark:text-slate-950"
                            >
                                Daftar &amp; Ambil License Key di yankep.or.id →
                            </a>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        </div>

        {{-- Form Aktivasi License Key --}}
        <div class="lg:col-span-6">
            <x-ui.card title="Aktivasi License Key" subtitle="Khusus Admin RS (`role:admin`) — masukkan key berformat YNKP-...">
                @if ($errors->any())
                    <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                        {{ $errors->first() }}
                    </div>
                @endif

                @if (auth()->user()?->hasRole('admin'))
                    <form method="POST" action="{{ route('license.activate.store') }}" class="space-y-4">
                        @csrf
                        <div>
                            <label for="license_key" class="block text-xs font-medium text-slate-700 dark:text-slate-300">
                                License Key Resmi (yankep.or.id)
                            </label>
                            <textarea
                                id="license_key"
                                name="license_key"
                                rows="5"
                                required
                                placeholder="YNKP-eyJsaWNlbnNlX2lkIjoiLi4uIn0.xxxxxxxxxxxx"
                                class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white p-3 font-mono text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                            >{{ old('license_key') }}</textarea>
                        </div>

                        <x-ui.button type="submit" variant="primary" class="w-full">
                            Verifikasi &amp; Aktivasi Lisensi
                        </x-ui.button>
                    </form>
                @elseif (! empty($status['expired']) && ! auth()->check())
                    <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                        <strong>Mode Pemulihan Admin RS:</strong> Lisensi telah kedaluwarsa sehingga login dinonaktifkan.
                        Admin RS dapat memperbarui License Key langsung di bawah ini dengan verifikasi kredensial Admin (tanpa perlu SSH).
                    </div>
                    <form method="POST" action="{{ route('license.recover') }}" class="space-y-3">
                        @csrf
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label for="recovery_username" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Username Admin</label>
                                <input id="recovery_username" name="username" type="text" required value="{{ old('username') }}" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white" />
                            </div>
                            <div>
                                <label for="recovery_pin" class="block text-xs font-medium text-slate-700 dark:text-slate-300">PIN Admin</label>
                                <input id="recovery_pin" name="pin" type="password" required class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white" />
                            </div>
                            <div>
                                <label for="recovery_otp" class="block text-xs font-medium text-slate-700 dark:text-slate-300">OTP Authenticator</label>
                                <input id="recovery_otp" name="otp" type="text" inputmode="numeric" maxlength="6" required class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white" />
                            </div>
                        </div>
                        <div>
                            <label for="recovery_license_key" class="block text-xs font-medium text-slate-700 dark:text-slate-300">License Key Perpanjangan (yankep.or.id)</label>
                            <textarea id="recovery_license_key" name="license_key" rows="4" required class="mt-1 block w-full rounded-xl border border-slate-300 bg-white p-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('license_key') }}</textarea>
                        </div>
                        <x-ui.button type="submit" variant="primary" class="w-full">
                            Verifikasi Admin &amp; Perbarui Lisensi
                        </x-ui.button>
                    </form>
                @else
                    <p class="text-xs text-slate-600 dark:text-slate-400">
                        Hanya <strong>Admin RS</strong> yang dapat memasukkan atau memperbarui License Key.
                        @guest
                            Silakan <a href="{{ route('auth.login') }}" class="font-semibold text-sky-600 underline dark:text-cyan-400">login sebagai Admin RS</a> terlebih dahulu.
                        @endguest
                    </p>
                @endif
            </x-ui.card>
        </div>
    </div>
</div>
@endsection
