@extends('layouts.app')

@section('title', 'Pengaturan RS (Tenant Settings)')
@section('page_title', 'Pengaturan Operasional & Integrasi RS')

@section('content')
@php
    use App\Modules\Master\Domain\Enums\TenantSettingGroup;
    use App\Modules\Master\Domain\Enums\TenantSettingValueType;
@endphp
<div
    x-data="{
        resetModalOpen: false,
    }"
    @keydown.escape.window="resetModalOpen = false"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
            <p class="font-semibold">Terdapat kesalahan validasi pada pengaturan:</p>
            <ul class="mt-1 list-disc pl-5 text-xs">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- KPI Summary Bar --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Parameter Kustom Aktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">
                {{ $summary['total_overrides'] }}
            </p>
            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Override aktif pada tenant ini</p>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Keamanan Workstation (3FA)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">
                {{ $summary['idle_timeout_minutes'] }} <span class="text-sm font-normal text-slate-500">mnt</span>
            </p>
            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                Idle timeout · Maks gagal login: <span class="font-mono tabular-nums">{{ $summary['max_failed_attempts'] }}×</span>
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Status Bridging Eksternal</p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $summary['satusehat_enabled'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' }}">
                    SATUSEHAT: {{ $summary['satusehat_enabled'] ? 'AKTIF' : 'OFF' }}
                </span>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $summary['bpjs_enabled'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' }}">
                    BPJS: {{ $summary['bpjs_enabled'] ? 'AKTIF' : 'OFF' }}
                </span>
            </div>
            <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">Kredensial terenkripsi AES-256</p>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Pembaruan Terakhir</p>
            <p class="mt-1 font-mono text-sm font-semibold tabular-nums text-slate-900 dark:text-white">
                {{ $summary['last_updated_at'] ? \Illuminate\Support\Carbon::parse($summary['last_updated_at'])->setTimezone($tenant?->timezone ?? 'Asia/Jakarta')->format('d/m/Y H:i') : 'Belum ada kustomisasi' }}
            </p>
            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                Tenant: <span class="font-mono font-semibold">{{ $tenant?->code ?? '—' }}</span>
            </p>
        </div>
    </div>

    {{-- Main 2-Column Layout --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        {{-- Left Group Navigation --}}
        <aside class="lg:col-span-3">
            <div class="rounded-2xl border border-slate-200/80 bg-white p-3 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
                <p class="px-2.5 pb-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                    Kategori Pengaturan
                </p>
                <nav class="space-y-1">
                    @foreach ($groups as $groupItem)
                        @php
                            $isActive = $groupItem === $activeGroup;
                            $overrideCount = $summary['per_group'][$groupItem->value] ?? 0;
                        @endphp
                        <a
                            href="{{ route('admin.master.settings.index', ['group' => $groupItem->value]) }}"
                            class="flex items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ $isActive ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-200/80 dark:bg-cyan-500/15 dark:text-cyan-300 dark:ring-cyan-500/30' : 'text-slate-700 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800/60' }}"
                        >
                            <span class="truncate">{{ $groupItem->label() }}</span>
                            <div class="flex shrink-0 items-center gap-1.5">
                                @if ($overrideCount > 0)
                                    <span class="rounded-full bg-sky-100 px-2 py-0.5 font-mono text-[10px] font-semibold tabular-nums text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300">
                                        {{ $overrideCount }}
                                    </span>
                                @endif
                                <span class="rounded-md px-1.5 py-0.5 font-mono text-[10px] font-semibold {{ $groupItem->isReadOnly() ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' }}">
                                    {{ $groupItem->badge() }}
                                </span>
                            </div>
                        </a>
                    @endforeach
                </nav>
            </div>
        </aside>

        {{-- Right Active Group Content --}}
        <section class="space-y-5 lg:col-span-9">
            @if ($activeGroup->isReadOnly())
                {{-- SYSTEM & LICENSE PANEL --}}
                <x-ui.card :title="$activeGroup->label()" :subtitle="$activeGroup->description()">
                    <div class="space-y-5">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                            Key berawalan <code class="font-mono font-semibold">license.*</code> dan <code class="font-mono font-semibold">system.*</code> dikunci dari pengubahan massal. Aktivasi atau pembaruan License Key resmi dilakukan khusus melalui formulir verifikasi lisensi di bawah ini.
                        </div>

                        <div class="rounded-xl border border-slate-200/80 p-4 dark:border-slate-800">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Identitas Tenant Global</p>
                            <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Kode Tenant</dt>
                                    <dd class="mt-0.5 font-mono font-semibold text-slate-900 dark:text-white">{{ $tenant?->code ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Nama Tenant</dt>
                                    <dd class="mt-0.5 font-medium text-slate-900 dark:text-white">{{ $tenant?->name ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Subdomain</dt>
                                    <dd class="mt-0.5 font-mono text-slate-700 dark:text-slate-300">{{ $tenant?->subdomain ?? '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500 dark:text-slate-400">Zona Waktu</dt>
                                    <dd class="mt-0.5 font-mono text-slate-700 dark:text-slate-300">{{ $tenant?->timezone ?? 'Asia/Jakarta' }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="grid grid-cols-1 gap-5 xl:grid-cols-12">
                            {{-- Status Lisensi & Pendaftaran Resmi --}}
                            <div class="space-y-4 rounded-xl border border-slate-200/80 p-4 dark:border-slate-800 xl:col-span-7">
                                <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 p-3.5 dark:bg-slate-800/60">
                                    <div>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">Status Verifikasi Kriptografi (Ed25519)</p>
                                        <p class="mt-0.5 text-sm font-semibold text-slate-900 dark:text-white">
                                            {{ ($licenseState['valid'] ?? false) ? 'Lisensi Aktif & Sah' : 'Belum Berlisensi / Tidak Valid' }}
                                        </p>
                                    </div>
                                    <x-ui.badge :variant="($licenseState['valid'] ?? false) ? 'verified' : 'critical'">
                                        {{ ($licenseState['valid'] ?? false) ? 'VERIFIED' : 'REQUIRED' }}
                                    </x-ui.badge>
                                </div>

                                @if (! ($licenseState['valid'] ?? false) && ! empty($licenseState['reason']))
                                    <x-ui.alert-clinical level="warning" title="Izin Lisensi Diperlukan">
                                        {{ $licenseState['reason'] }}
                                    </x-ui.alert-clinical>
                                @endif

                                @if (! empty($licenseState['expiring_soon']))
                                    <x-ui.alert-clinical level="warning" title="Masa Berlaku Lisensi Segera Habis (H-{{ $licenseState['days_remaining'] }})">
                                        Lisensi RS akan berakhir pada <span class="font-mono font-semibold">{{ $licenseState['valid_to'] }}</span>.
                                        Segera perpanjang di yankep.or.id agar seluruh user tetap dapat login tanpa gangguan pelayanan.
                                    </x-ui.alert-clinical>
                                @endif

                                @if (! empty($licenseState['sync_error']))
                                    <x-ui.alert-clinical level="warning" title="Mode Grace Period Redis (24 Jam)">
                                        Sinkronisasi terakhir ke server lisensi gagal: {{ $licenseState['sync_error'] }}.
                                        Operasional tetap berjalan menggunakan cache Redis hingga {{ $licenseState['expires_cache_at'] ?? '-' }}.
                                    </x-ui.alert-clinical>
                                @endif

                                @if (! empty($licenseState['over_quota']))
                                    <x-ui.alert-clinical level="critical" title="Kuota User Melebihi Lisensi">
                                        Jumlah user aktif ({{ $licenseState['active_users'] }}) melebihi batas lisensi ({{ $licenseState['max_users'] }}).
                                        Penambahan user baru dikunci sementara hingga kuota disesuaikan atau lisensi di-upgrade di yankep.or.id.
                                    </x-ui.alert-clinical>
                                @endif

                                <dl class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200/80 p-3.5 text-xs sm:grid-cols-2 dark:border-slate-800">
                                    <div>
                                        <dt class="text-slate-400">License</dt>
                                        <dd class="mt-0.5 font-mono font-semibold text-sky-600 dark:text-cyan-400">{{ $licenseState['license'] ?? $licenseState['key_preview'] ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Tenant Name</dt>
                                        <dd class="mt-0.5 font-semibold text-slate-900 dark:text-white">{{ $licenseState['tenant_name'] ?? $tenant?->name ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Tenant Code</dt>
                                        <dd class="mt-0.5 font-mono text-slate-700 dark:text-slate-300">{{ $licenseState['tenant_code'] ?? $tenant?->code ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Valid To</dt>
                                        <dd class="mt-0.5 font-mono tabular-nums {{ ! empty($licenseState['expired']) ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-700 dark:text-slate-300' }}">
                                            {{ $licenseState['valid_to'] ?? ($licenseState['payload'] ? 'Selamanya' : '—') }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Current User / Max User</dt>
                                        <dd class="mt-0.5 font-mono font-semibold tabular-nums {{ ! empty($licenseState['over_quota']) ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                            {{ $licenseState['current_user'] ?? $licenseState['active_users'] ?? 0 }} / {{ $licenseState['max_user'] ?? $licenseState['max_users'] ?? 'Unlimited' }}
                                            @if (($licenseState['remaining_seats'] ?? null) !== null)
                                                <span class="font-sans font-normal text-slate-500 dark:text-slate-400">(sisa {{ $licenseState['remaining_seats'] }})</span>
                                            @endif
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-slate-400">Sinkronisasi Redis (TTL 24 Jam)</dt>
                                        <dd class="mt-0.5 font-mono tabular-nums text-slate-600 dark:text-slate-300">{{ $licenseState['synced_at'] ?? '—' }}</dd>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <dt class="text-slate-400">Instance Fingerprint</dt>
                                        <dd class="mt-0.5 break-all font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $licenseState['instance_id'] ?? '—' }}</dd>
                                    </div>
                                </dl>

                                <div class="rounded-xl border border-sky-200/80 bg-sky-50/70 p-3.5 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200">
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
                                            class="inline-flex min-h-[36px] items-center gap-2 rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-sky-500 dark:bg-cyan-500 dark:text-slate-950"
                                        >
                                            Daftar &amp; Ambil License Key di yankep.or.id &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>

                            {{-- Form Aktivasi License Key --}}
                            <div class="rounded-xl border border-slate-200/80 p-4 dark:border-slate-800 xl:col-span-5">
                                <p class="text-sm font-semibold text-slate-900 dark:text-white">Aktivasi License Key</p>
                                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                    Khusus Admin RS (<code class="font-mono">role:admin</code>) — masukkan key berformat <code class="font-mono">YNKP-...</code>
                                </p>

                                <form method="POST" action="{{ route('admin.master.settings.license.activate') }}" class="mt-4 space-y-4">
                                    @csrf
                                    <div>
                                        <label for="license_key" class="block text-xs font-medium text-slate-700 dark:text-slate-300">
                                            License Key Resmi (yankep.or.id)
                                        </label>
                                        <textarea
                                            id="license_key"
                                            name="license_key"
                                            rows="6"
                                            required
                                            placeholder="YNKP-eyJsaWNlbnNlX2lkIjoiLi4uIn0.xxxxxxxxxxxx"
                                            class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white p-3 font-mono text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                                        >{{ old('license_key') }}</textarea>
                                    </div>

                                    <x-ui.button type="submit" variant="primary" class="w-full">
                                        Verifikasi &amp; Aktivasi Lisensi
                                    </x-ui.button>
                                </form>
                            </div>
                        </div>
                    </div>
                </x-ui.card>
            @else
                {{-- EDITABLE GROUP FORM --}}
                <x-ui.card :title="$activeGroup->label()" :subtitle="$activeGroup->description()">
                    <x-slot:actions>
                        @if (($summary['per_group'][$activeGroup->value] ?? 0) > 0)
                            <button
                                type="button"
                                @click="resetModalOpen = true"
                                class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20"
                            >
                                Reset Grup ke Default
                            </button>
                        @endif
                    </x-slot:actions>

                    <form
                        method="POST"
                        action="{{ route('admin.master.settings.update-group', ['group' => $activeGroup->value]) }}"
                        class="space-y-5"
                    >
                        @csrf
                        @method('PUT')

                        @php
                            $uiColorKeys = [
                                'ui.color_preset',
                                'ui.custom_primary_color',
                                'ui.custom_accent_color',
                                'ui.light_bg_preset',
                                'ui.custom_light_bg_color',
                                'ui.sidebar_bg_preset',
                                'ui.custom_sidebar_bg_color',
                                'ui.card_bg_preset',
                                'ui.custom_card_bg_color',
                            ];
                            $itemsByKey = collect($items)->keyBy(static fn (array $entry): string => $entry['definition']->key);
                        @endphp

                        @if ($activeGroup === TenantSettingGroup::UI && $itemsByKey->has('ui.color_preset'))
                            @php
                                $presetItem = $itemsByKey->get('ui.color_preset');
                                $primaryItem = $itemsByKey->get('ui.custom_primary_color');
                                $accentItem = $itemsByKey->get('ui.custom_accent_color');
                                $lightBgPresetItem = $itemsByKey->get('ui.light_bg_preset');
                                $lightBgHexItem = $itemsByKey->get('ui.custom_light_bg_color');
                                $sidebarBgPresetItem = $itemsByKey->get('ui.sidebar_bg_preset');
                                $sidebarBgHexItem = $itemsByKey->get('ui.custom_sidebar_bg_color');
                                $cardBgPresetItem = $itemsByKey->get('ui.card_bg_preset');
                                $cardBgHexItem = $itemsByKey->get('ui.custom_card_bg_color');
                                $currentPreset = (string) old('values.ui_color_preset', $presetItem['value']);
                                $currentPrimary = strtoupper((string) old('values.ui_custom_primary_color', $primaryItem['value']));
                                $currentAccent = strtoupper((string) old('values.ui_custom_accent_color', $accentItem['value']));
                                $currentLightBgPreset = (string) old('values.ui_light_bg_preset', $lightBgPresetItem['value'] ?? 'clinical_slate');
                                $currentLightBgHex = strtoupper((string) old('values.ui_custom_light_bg_color', $lightBgHexItem['value'] ?? '#F8FAFC'));
                                $currentSidebarBgPreset = (string) old('values.ui_sidebar_bg_preset', $sidebarBgPresetItem['value'] ?? 'pure_white');
                                $currentSidebarBgHex = strtoupper((string) old('values.ui_custom_sidebar_bg_color', $sidebarBgHexItem['value'] ?? '#FFFFFF'));
                                $currentCardBgPreset = (string) old('values.ui_card_bg_preset', $cardBgPresetItem['value'] ?? 'pure_white');
                                $currentCardBgHex = strtoupper((string) old('values.ui_custom_card_bg_color', $cardBgHexItem['value'] ?? '#FFFFFF'));
                                $isColorOverridden = $presetItem['is_overridden']
                                    || $primaryItem['is_overridden']
                                    || $accentItem['is_overridden']
                                    || ($lightBgPresetItem['is_overridden'] ?? false)
                                    || ($lightBgHexItem['is_overridden'] ?? false)
                                    || ($sidebarBgPresetItem['is_overridden'] ?? false)
                                    || ($sidebarBgHexItem['is_overridden'] ?? false)
                                    || ($cardBgPresetItem['is_overridden'] ?? false)
                                    || ($cardBgHexItem['is_overridden'] ?? false);
                                $quickInspirationColors = [
                                    ['hex' => '#0F766E', 'name' => 'Deep Teal'],
                                    ['hex' => '#1D4ED8', 'name' => 'Cobalt'],
                                    ['hex' => '#4338CA', 'name' => 'Royal Indigo'],
                                    ['hex' => '#6D28D9', 'name' => 'Amethyst'],
                                    ['hex' => '#0E7490', 'name' => 'Ocean Cyan'],
                                    ['hex' => '#334155', 'name' => 'Graphite'],
                                ];
                                $quickLightBgColors = [
                                    ['hex' => '#F8FAFC', 'name' => 'Clinical Slate'],
                                    ['hex' => '#FFFFFF', 'name' => 'Pure Pearl'],
                                    ['hex' => '#FAF8F5', 'name' => 'Warm Alabaster'],
                                    ['hex' => '#F0F7FF', 'name' => 'Ice Mist'],
                                    ['hex' => '#F0FDF9', 'name' => 'Mint Dew'],
                                    ['hex' => '#F5F3FF', 'name' => 'Lavender Fog'],
                                    ['hex' => '#F3F4F6', 'name' => 'Soft Neutral'],
                                ];
                                $quickSidebarColors = [
                                    ['hex' => '#FFFFFF', 'name' => 'Pure White'],
                                    ['hex' => '#F8FAFC', 'name' => 'Soft Slate'],
                                    ['hex' => '#FAF7F2', 'name' => 'Warm Linen'],
                                    ['hex' => '#0F172A', 'name' => 'Deep Navy'],
                                    ['hex' => '#0F2933', 'name' => 'Midnight Teal'],
                                    ['hex' => '#1E1B4B', 'name' => 'Dark Indigo'],
                                ];
                                $quickCardColors = [
                                    ['hex' => '#FFFFFF', 'name' => 'Pure White'],
                                    ['hex' => '#FCFCFD', 'name' => 'Porcelain'],
                                    ['hex' => '#FFFDF9', 'name' => 'Warm Ivory'],
                                    ['hex' => '#F8FBFF', 'name' => 'Cool Frost'],
                                    ['hex' => '#F7FEFC', 'name' => 'Soft Mint'],
                                    ['hex' => '#F8FAFC', 'name' => 'Soft Pearl'],
                                ];
                            @endphp
                            <div
                                x-data="uiColorStudio({
                                    initialPreset: @js($currentPreset),
                                    initialPrimary: @js($currentPrimary),
                                    initialAccent: @js($currentAccent),
                                    initialLightBgPreset: @js($currentLightBgPreset),
                                    initialLightBgHex: @js($currentLightBgHex),
                                    initialSidebarBgPreset: @js($currentSidebarBgPreset),
                                    initialSidebarBgHex: @js($currentSidebarBgHex),
                                    initialCardBgPreset: @js($currentCardBgPreset),
                                    initialCardBgHex: @js($currentCardBgHex),
                                    presets: @js($colorPresets),
                                    lightBgPresets: @js($lightBgPresets),
                                    sidebarBgPresets: @js($sidebarBgPresets),
                                    cardBgPresets: @js($cardBgPresets),
                                })"
                                class="space-y-5 rounded-2xl border border-slate-200/80 bg-slate-50/60 p-4 dark:border-slate-800 dark:bg-slate-950/40 sm:p-5"
                            >
                                <input type="hidden" name="values[ui_color_preset]" :value="preset">
                                <input type="hidden" name="values[ui_light_bg_preset]" :value="lightBgPreset">
                                <input type="hidden" name="values[ui_sidebar_bg_preset]" :value="sidebarBgPreset">
                                <input type="hidden" name="values[ui_card_bg_preset]" :value="cardBgPreset">

                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">
                                                Palet Warna Tampilan Website
                                            </h3>
                                            @if ($isColorOverridden)
                                                <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300">
                                                    Kustom RS
                                                </span>
                                            @else
                                                <span class="rounded-full bg-slate-200/70 px-2 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                                    Default
                                                </span>
                                            @endif
                                            <span
                                                x-show="isPreviewing"
                                                x-cloak
                                                class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300"
                                            >
                                                <span class="h-1.5 w-1.5 rounded-full bg-sky-600 dark:bg-cyan-400"></span>
                                                Pratinjau Langsung (Belum Disimpan)
                                            </span>
                                        </div>
                                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                            Pilih salah satu tema warna elegan atau buat kombinasi warna kustom RS. Klik pilihan untuk melihat pratinjau langsung pada seluruh antarmuka.
                                        </p>
                                    </div>

                                    <button
                                        type="button"
                                        x-show="isPreviewing"
                                        x-cloak
                                        @click="revertPreview()"
                                        class="cursor-pointer rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                                    >
                                        Batalkan Pratinjau
                                    </button>
                                </div>

                                {{-- Curated Elegant Preset Cards + Custom Option --}}
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($colorPresets as $presetKey => $presetMeta)
                                        <button
                                            type="button"
                                            data-testid="color-preset-{{ $presetKey }}"
                                            @click="selectPreset('{{ $presetKey }}')"
                                            :class="preset === '{{ $presetKey }}'
                                                ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                : 'border-slate-200/90 bg-white/80 hover:border-slate-300 hover:bg-white dark:border-slate-800 dark:bg-slate-900/60 dark:hover:border-slate-700'"
                                            class="group relative flex cursor-pointer flex-col gap-2.5 rounded-xl border p-3.5 text-left transition"
                                        >
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-1.5">
                                                    @foreach ($presetMeta['swatches'] as $swatchHex)
                                                        <span
                                                            class="h-4 w-4 rounded-full ring-1 ring-black/10 dark:ring-white/15"
                                                            style="background-color: {{ $swatchHex }};"
                                                        ></span>
                                                    @endforeach
                                                </div>
                                                <span
                                                    x-show="preset === '{{ $presetKey }}'"
                                                    x-cloak
                                                    class="flex h-5 w-5 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                                >
                                                    <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </div>
                                            <div>
                                                <p class="text-xs font-semibold text-slate-900 dark:text-white">{{ $presetMeta['label'] }}</p>
                                                <p class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400">{{ $presetMeta['tagline'] }}</p>
                                            </div>
                                        </button>
                                    @endforeach

                                    {{-- Custom Color Mode Card --}}
                                    <button
                                        type="button"
                                        data-testid="color-preset-custom"
                                        @click="selectPreset('custom')"
                                        :class="preset === 'custom'
                                            ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                            : 'border-dashed border-slate-300 bg-white/70 hover:border-slate-400 hover:bg-white dark:border-slate-700 dark:bg-slate-900/50 dark:hover:border-slate-600'"
                                        class="group relative flex cursor-pointer flex-col gap-2.5 rounded-xl border p-3.5 text-left transition"
                                    >
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-1.5">
                                                <span
                                                    class="h-4 w-4 rounded-full ring-1 ring-black/10 dark:ring-white/15"
                                                    :style="'background-color: ' + (isValidHex(primaryHex) ? primaryHex : '#0284C7')"
                                                ></span>
                                                <span
                                                    class="h-4 w-4 rounded-full ring-1 ring-black/10 dark:ring-white/15"
                                                    :style="'background-color: ' + (isValidHex(accentHex) ? accentHex : '#06B6D4')"
                                                ></span>
                                                <span class="h-4 w-4 rounded-full bg-gradient-to-tr from-indigo-500 via-teal-400 to-sky-400 ring-1 ring-black/10 dark:ring-white/15"></span>
                                            </div>
                                            <span
                                                x-show="preset === 'custom'"
                                                x-cloak
                                                class="flex h-5 w-5 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                            >
                                                <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                        </div>
                                        <div>
                                            <p class="text-xs font-semibold text-slate-900 dark:text-white">Kustom (Warna Sendiri)</p>
                                            <p class="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400">
                                                Atur warna utama &amp; aksen HEX sesuai identitas brand RS
                                            </p>
                                        </div>
                                    </button>
                                </div>

                                @error('values.ui_color_preset')
                                    <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                @enderror

                                {{-- Custom HEX Pickers (always in DOM so valid HEX values submit cleanly) --}}
                                <div
                                    x-show="preset === 'custom'"
                                    x-cloak
                                    x-transition.opacity.duration.150ms
                                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200/80 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 md:grid-cols-2"
                                >
                                    <div class="space-y-2">
                                        <label for="setting_ui_custom_primary_color" class="block text-xs font-semibold text-slate-800 dark:text-slate-200">
                                            Warna Utama Kustom (Light Mode)
                                        </label>
                                        <div class="flex items-center gap-2.5">
                                            <input
                                                type="color"
                                                :value="isValidHex(primaryHex) ? primaryHex : '#0284C7'"
                                                @input="primaryHex = $event.target.value.toUpperCase()"
                                                aria-label="Pilih warna utama kustom"
                                                class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                                            >
                                            <input
                                                id="setting_ui_custom_primary_color"
                                                type="text"
                                                name="values[ui_custom_primary_color]"
                                                :value="primaryHex"
                                                @input="syncPrimaryText($event.target.value)"
                                                maxlength="7"
                                                placeholder="#0284C7"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                            >
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                            <span class="text-[10px] text-slate-400 dark:text-slate-500">Inspirasi:</span>
                                            @foreach ($quickInspirationColors as $insp)
                                                <button
                                                    type="button"
                                                    @click="primaryHex = '{{ $insp['hex'] }}'"
                                                    title="{{ $insp['name'] }} ({{ $insp['hex'] }})"
                                                    class="h-4 w-4 cursor-pointer rounded-full ring-1 ring-black/15 transition hover:scale-110 dark:ring-white/20"
                                                    style="background-color: {{ $insp['hex'] }};"
                                                ></button>
                                            @endforeach
                                        </div>
                                        @error('values.ui_custom_primary_color')
                                            <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <label for="setting_ui_custom_accent_color" class="block text-xs font-semibold text-slate-800 dark:text-slate-200">
                                                Warna Aksen Kustom (Dark Mode &amp; Gradien)
                                            </label>
                                            <button
                                                type="button"
                                                @click="matchAccentToPrimary()"
                                                class="cursor-pointer text-[11px] font-medium text-sky-600 hover:underline dark:text-cyan-400"
                                            >
                                                Samakan dengan Utama
                                            </button>
                                        </div>
                                        <div class="flex items-center gap-2.5">
                                            <input
                                                type="color"
                                                :value="isValidHex(accentHex) ? accentHex : '#06B6D4'"
                                                @input="accentHex = $event.target.value.toUpperCase()"
                                                aria-label="Pilih warna aksen kustom"
                                                class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                                            >
                                            <input
                                                id="setting_ui_custom_accent_color"
                                                type="text"
                                                name="values[ui_custom_accent_color]"
                                                :value="accentHex"
                                                @input="syncAccentText($event.target.value)"
                                                maxlength="7"
                                                placeholder="#06B6D4"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                            >
                                        </div>
                                        <p class="text-[11px] text-slate-400 dark:text-slate-500">
                                            Skala 11 tingkat warna otomatis dibentuk dengan kecerahan optimal untuk Dark Mode.
                                        </p>
                                        @error('values.ui_custom_accent_color')
                                            <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>

                                {{-- Light Mode Canvas Background Selector --}}
                                <div class="space-y-3 border-t border-slate-200/80 pt-4 dark:border-slate-800">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                                Warna Latar Belakang Website (Light Mode)
                                            </h4>
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                Mengatur nuansa warna kanvas halaman saat Light Mode aktif (Dark Mode tetap menggunakan gelap klinis).
                                            </p>
                                        </div>
                                        <span class="rounded-full bg-slate-200/70 px-2.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                            Khusus Light Mode
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
                                        @foreach ($lightBgPresets as $bgKey => $bgMeta)
                                            <button
                                                type="button"
                                                data-testid="light-bg-preset-{{ $bgKey }}"
                                                @click="selectLightBgPreset('{{ $bgKey }}')"
                                                :class="lightBgPreset === '{{ $bgKey }}'
                                                    ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                    : 'border-slate-200/90 bg-white/80 hover:border-slate-300 hover:bg-white dark:border-slate-800 dark:bg-slate-900/60 dark:hover:border-slate-700'"
                                                class="flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 text-left transition"
                                            >
                                                {{-- Mini canvas + white card preview --}}
                                                <span
                                                    class="flex h-10 w-12 shrink-0 items-center justify-center rounded-lg border p-1.5"
                                                    style="background-color: {{ $bgMeta['hex'] }}; border-color: {{ $bgMeta['border_hex'] }};"
                                                >
                                                    <span class="h-full w-full rounded bg-white shadow-2xs ring-1 ring-slate-200/80"></span>
                                                </span>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">{{ $bgMeta['label'] }}</p>
                                                    <p class="truncate font-mono text-[10px] text-slate-400 dark:text-slate-500">{{ $bgMeta['hex'] }}</p>
                                                </div>
                                                <span
                                                    x-show="lightBgPreset === '{{ $bgKey }}'"
                                                    x-cloak
                                                    class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                                >
                                                    <svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </button>
                                        @endforeach

                                        {{-- Custom Light Background Card --}}
                                        <button
                                            type="button"
                                            data-testid="light-bg-preset-custom"
                                            @click="selectLightBgPreset('custom')"
                                            :class="lightBgPreset === 'custom'
                                                ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                : 'border-dashed border-slate-300 bg-white/70 hover:border-slate-400 hover:bg-white dark:border-slate-700 dark:bg-slate-900/50 dark:hover:border-slate-600'"
                                            class="flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 text-left transition"
                                        >
                                            <span
                                                class="flex h-10 w-12 shrink-0 items-center justify-center rounded-lg border border-slate-300 p-1.5"
                                                :style="'background-color: ' + (isValidHex(lightBgHex) ? lightBgHex : '#F8FAFC')"
                                            >
                                                <span class="h-full w-full rounded bg-white shadow-2xs ring-1 ring-slate-200/80"></span>
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">Kustom HEX</p>
                                                <p class="truncate font-mono text-[10px] text-slate-400 dark:text-slate-500" x-text="isValidHex(lightBgHex) ? lightBgHex : '#F8FAFC'"></p>
                                            </div>
                                            <span
                                                x-show="lightBgPreset === 'custom'"
                                                x-cloak
                                                class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                            >
                                                <svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                        </button>
                                    </div>

                                    @error('values.ui_light_bg_preset')
                                        <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                    @enderror

                                    {{-- Custom Light Background HEX Picker --}}
                                    <div
                                        x-show="lightBgPreset === 'custom'"
                                        x-cloak
                                        x-transition.opacity.duration.150ms
                                        class="rounded-xl border border-slate-200/80 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"
                                    >
                                        <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-center">
                                            <div class="space-y-2 md:col-span-6">
                                                <label for="setting_ui_custom_light_bg_color" class="block text-xs font-semibold text-slate-800 dark:text-slate-200">
                                                    Kode Warna Latar Belakang Kustom (Light Mode)
                                                </label>
                                                <div class="flex items-center gap-2.5">
                                                    <input
                                                        type="color"
                                                        :value="isValidHex(lightBgHex) ? lightBgHex : '#F8FAFC'"
                                                        @input="lightBgHex = $event.target.value.toUpperCase()"
                                                        aria-label="Pilih warna latar belakang kustom Light Mode"
                                                        class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                                                    >
                                                    <input
                                                        id="setting_ui_custom_light_bg_color"
                                                        type="text"
                                                        name="values[ui_custom_light_bg_color]"
                                                        :value="lightBgHex"
                                                        @input="syncLightBgText($event.target.value)"
                                                        maxlength="7"
                                                        placeholder="#F8FAFC"
                                                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    >
                                                </div>
                                                @error('values.ui_custom_light_bg_color')
                                                    <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div class="space-y-1.5 md:col-span-6">
                                                <p class="text-[11px] font-medium text-slate-600 dark:text-slate-300">
                                                    Saran Nuansa Pastel Nyaman di Mata:
                                                </p>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    @foreach ($quickLightBgColors as $bgInsp)
                                                        <button
                                                            type="button"
                                                            @click="lightBgHex = '{{ $bgInsp['hex'] }}'"
                                                            title="{{ $bgInsp['name'] }} ({{ $bgInsp['hex'] }})"
                                                            class="h-6 w-6 cursor-pointer rounded-lg border border-slate-300 shadow-2xs transition hover:scale-110 dark:border-slate-600"
                                                            style="background-color: {{ $bgInsp['hex'] }};"
                                                        ></button>
                                                    @endforeach
                                                </div>
                                                <p class="text-[11px] text-slate-400 dark:text-slate-500">
                                                    Gunakan warna cerah/lembut agar kontras dengan kartu putih dan teks klinis tetap optimal.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Sidebar Background Selector (Light Mode) --}}
                                <div class="space-y-3 border-t border-slate-200/80 pt-4 dark:border-slate-800">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                                Warna Sidebar Navigasi (Light Mode)
                                            </h4>
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                Pilih sidebar terang lembut atau sidebar gelap eksekutif (kontras teks &amp; ikon otomatis menyesuaikan).
                                            </p>
                                        </div>
                                        <span class="rounded-full bg-slate-200/70 px-2.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                            Auto-Kontras
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
                                        @foreach ($sidebarBgPresets as $sbKey => $sbMeta)
                                            <button
                                                type="button"
                                                data-testid="sidebar-bg-preset-{{ $sbKey }}"
                                                @click="selectSidebarBgPreset('{{ $sbKey }}')"
                                                :class="sidebarBgPreset === '{{ $sbKey }}'
                                                    ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                    : 'border-slate-200/90 bg-white/80 hover:border-slate-300 hover:bg-white dark:border-slate-800 dark:bg-slate-900/60 dark:hover:border-slate-700'"
                                                class="flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 text-left transition"
                                            >
                                                <span
                                                    class="flex h-10 w-12 shrink-0 overflow-hidden rounded-lg border"
                                                    style="border-color: {{ $sbMeta['border_hex'] }}; background-color: #F8FAFC;"
                                                >
                                                    <span
                                                        class="flex h-full w-5 flex-col gap-1 p-1"
                                                        style="background-color: {{ $sbMeta['hex'] }};"
                                                    >
                                                        <span class="h-1 w-full rounded-full {{ $sbMeta['is_dark'] ? 'bg-white/60' : 'bg-slate-400/60' }}"></span>
                                                        <span class="h-1 w-3/4 rounded-full {{ $sbMeta['is_dark'] ? 'bg-white/35' : 'bg-slate-300' }}"></span>
                                                    </span>
                                                    <span class="flex-1 bg-slate-50"></span>
                                                </span>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">{{ $sbMeta['label'] }}</p>
                                                    <p class="truncate font-mono text-[10px] text-slate-400 dark:text-slate-500">
                                                        {{ $sbMeta['hex'] }}{{ $sbMeta['is_dark'] ? ' · Gelap' : '' }}
                                                    </p>
                                                </div>
                                                <span
                                                    x-show="sidebarBgPreset === '{{ $sbKey }}'"
                                                    x-cloak
                                                    class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                                >
                                                    <svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </button>
                                        @endforeach

                                        <button
                                            type="button"
                                            data-testid="sidebar-bg-preset-custom"
                                            @click="selectSidebarBgPreset('custom')"
                                            :class="sidebarBgPreset === 'custom'
                                                ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                : 'border-dashed border-slate-300 bg-white/70 hover:border-slate-400 hover:bg-white dark:border-slate-700 dark:bg-slate-900/50 dark:hover:border-slate-600'"
                                            class="flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 text-left transition"
                                        >
                                            <span class="flex h-10 w-12 shrink-0 overflow-hidden rounded-lg border border-slate-300 bg-slate-50">
                                                <span
                                                    class="h-full w-5"
                                                    :style="'background-color: ' + (isValidHex(sidebarBgHex) ? sidebarBgHex : '#FFFFFF')"
                                                ></span>
                                                <span class="flex-1"></span>
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">Kustom HEX</p>
                                                <p class="truncate font-mono text-[10px] text-slate-400 dark:text-slate-500" x-text="isValidHex(sidebarBgHex) ? sidebarBgHex : '#FFFFFF'"></p>
                                            </div>
                                            <span
                                                x-show="sidebarBgPreset === 'custom'"
                                                x-cloak
                                                class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                            >
                                                <svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                        </button>
                                    </div>

                                    @error('values.ui_sidebar_bg_preset')
                                        <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                    @enderror

                                    <div
                                        x-show="sidebarBgPreset === 'custom'"
                                        x-cloak
                                        x-transition.opacity.duration.150ms
                                        class="rounded-xl border border-slate-200/80 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"
                                    >
                                        <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-center">
                                            <div class="space-y-2 md:col-span-6">
                                                <label for="setting_ui_custom_sidebar_bg_color" class="block text-xs font-semibold text-slate-800 dark:text-slate-200">
                                                    Kode Warna Sidebar Kustom (HEX)
                                                </label>
                                                <div class="flex items-center gap-2.5">
                                                    <input
                                                        type="color"
                                                        :value="isValidHex(sidebarBgHex) ? sidebarBgHex : '#FFFFFF'"
                                                        @input="sidebarBgHex = $event.target.value.toUpperCase()"
                                                        aria-label="Pilih warna sidebar kustom"
                                                        class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                                                    >
                                                    <input
                                                        id="setting_ui_custom_sidebar_bg_color"
                                                        type="text"
                                                        name="values[ui_custom_sidebar_bg_color]"
                                                        :value="sidebarBgHex"
                                                        @input="syncSidebarBgText($event.target.value)"
                                                        maxlength="7"
                                                        placeholder="#FFFFFF"
                                                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    >
                                                </div>
                                                @error('values.ui_custom_sidebar_bg_color')
                                                    <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <div class="space-y-1.5 md:col-span-6">
                                                <p class="text-[11px] font-medium text-slate-600 dark:text-slate-300">Inspirasi Sidebar (Terang &amp; Gelap):</p>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    @foreach ($quickSidebarColors as $sbInsp)
                                                        <button
                                                            type="button"
                                                            @click="sidebarBgHex = '{{ $sbInsp['hex'] }}'"
                                                            title="{{ $sbInsp['name'] }} ({{ $sbInsp['hex'] }})"
                                                            class="h-6 w-6 cursor-pointer rounded-lg border border-slate-300 shadow-2xs transition hover:scale-110 dark:border-slate-600"
                                                            style="background-color: {{ $sbInsp['hex'] }};"
                                                        ></button>
                                                    @endforeach
                                                </div>
                                                <p class="text-[11px] text-slate-400 dark:text-slate-500">
                                                    Jika memilih warna gelap (mis. Navy/Indigo), teks menu sidebar otomatis menjadi terang.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Card Surface Selector (Light Mode) --}}
                                <div class="space-y-3 border-t border-slate-200/80 pt-4 dark:border-slate-800">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                                Warna Permukaan Card (Light Mode)
                                            </h4>
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                Mengatur warna permukaan kartu konten &amp; kartu KPI pada seluruh modul saat Light Mode aktif.
                                            </p>
                                        </div>
                                        <span class="rounded-full bg-slate-200/70 px-2.5 py-0.5 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                            Khusus Light Mode
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
                                        @foreach ($cardBgPresets as $cdKey => $cdMeta)
                                            <button
                                                type="button"
                                                data-testid="card-bg-preset-{{ $cdKey }}"
                                                @click="selectCardBgPreset('{{ $cdKey }}')"
                                                :class="cardBgPreset === '{{ $cdKey }}'
                                                    ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                    : 'border-slate-200/90 bg-white/80 hover:border-slate-300 hover:bg-white dark:border-slate-800 dark:bg-slate-900/60 dark:hover:border-slate-700'"
                                                class="flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 text-left transition"
                                            >
                                                <span class="flex h-10 w-12 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-100 p-1.5">
                                                    <span
                                                        class="h-full w-full rounded border shadow-2xs"
                                                        style="background-color: {{ $cdMeta['hex'] }}; border-color: {{ $cdMeta['border_hex'] }};"
                                                    ></span>
                                                </span>
                                                <div class="min-w-0 flex-1">
                                                    <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">{{ $cdMeta['label'] }}</p>
                                                    <p class="truncate font-mono text-[10px] text-slate-400 dark:text-slate-500">{{ $cdMeta['hex'] }}</p>
                                                </div>
                                                <span
                                                    x-show="cardBgPreset === '{{ $cdKey }}'"
                                                    x-cloak
                                                    class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                                >
                                                    <svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </button>
                                        @endforeach

                                        <button
                                            type="button"
                                            data-testid="card-bg-preset-custom"
                                            @click="selectCardBgPreset('custom')"
                                            :class="cardBgPreset === 'custom'
                                                ? 'border-sky-500 bg-white ring-2 ring-sky-500/20 shadow-xs dark:border-cyan-400 dark:bg-slate-900 dark:ring-cyan-400/20'
                                                : 'border-dashed border-slate-300 bg-white/70 hover:border-slate-400 hover:bg-white dark:border-slate-700 dark:bg-slate-900/50 dark:hover:border-slate-600'"
                                            class="flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 text-left transition"
                                        >
                                            <span class="flex h-10 w-12 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-slate-100 p-1.5">
                                                <span
                                                    class="h-full w-full rounded border border-slate-300 shadow-2xs"
                                                    :style="'background-color: ' + (isValidHex(cardBgHex) ? cardBgHex : '#FFFFFF')"
                                                ></span>
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p class="truncate text-xs font-semibold text-slate-900 dark:text-white">Kustom HEX</p>
                                                <p class="truncate font-mono text-[10px] text-slate-400 dark:text-slate-500" x-text="isValidHex(cardBgHex) ? cardBgHex : '#FFFFFF'"></p>
                                            </div>
                                            <span
                                                x-show="cardBgPreset === 'custom'"
                                                x-cloak
                                                class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950"
                                            >
                                                <svg class="h-2.5 w-2.5" viewBox="0 0 20 20" fill="currentColor">
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                        </button>
                                    </div>

                                    @error('values.ui_card_bg_preset')
                                        <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                    @enderror

                                    <div
                                        x-show="cardBgPreset === 'custom'"
                                        x-cloak
                                        x-transition.opacity.duration.150ms
                                        class="rounded-xl border border-slate-200/80 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"
                                    >
                                        <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-center">
                                            <div class="space-y-2 md:col-span-6">
                                                <label for="setting_ui_custom_card_bg_color" class="block text-xs font-semibold text-slate-800 dark:text-slate-200">
                                                    Kode Warna Card Kustom (HEX)
                                                </label>
                                                <div class="flex items-center gap-2.5">
                                                    <input
                                                        type="color"
                                                        :value="isValidHex(cardBgHex) ? cardBgHex : '#FFFFFF'"
                                                        @input="cardBgHex = $event.target.value.toUpperCase()"
                                                        aria-label="Pilih warna card kustom"
                                                        class="h-10 w-12 shrink-0 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                                                    >
                                                    <input
                                                        id="setting_ui_custom_card_bg_color"
                                                        type="text"
                                                        name="values[ui_custom_card_bg_color]"
                                                        :value="cardBgHex"
                                                        @input="syncCardBgText($event.target.value)"
                                                        maxlength="7"
                                                        placeholder="#FFFFFF"
                                                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                    >
                                                </div>
                                                @error('values.ui_custom_card_bg_color')
                                                    <p class="text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                                @enderror
                                            </div>
                                            <div class="space-y-1.5 md:col-span-6">
                                                <p class="text-[11px] font-medium text-slate-600 dark:text-slate-300">Saran Warna Permukaan Card:</p>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    @foreach ($quickCardColors as $cdInsp)
                                                        <button
                                                            type="button"
                                                            @click="cardBgHex = '{{ $cdInsp['hex'] }}'"
                                                            title="{{ $cdInsp['name'] }} ({{ $cdInsp['hex'] }})"
                                                            class="h-6 w-6 cursor-pointer rounded-lg border border-slate-300 shadow-2xs transition hover:scale-110 dark:border-slate-600"
                                                            style="background-color: {{ $cdInsp['hex'] }};"
                                                        ></button>
                                                    @endforeach
                                                </div>
                                                <p class="text-[11px] text-slate-400 dark:text-slate-500">
                                                    Pilih warna putih atau pastel sangat terang agar teks klinis &amp; tabel tetap tajam terbaca.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Live Component Preview Strip & Clinical Safety Note --}}
                                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200/70 bg-white/90 px-3.5 py-2.5 dark:border-slate-800 dark:bg-slate-900/80">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br from-sky-500 to-cyan-400 text-white shadow-xs">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                            </svg>
                                        </span>
                                        <span class="rounded-lg bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white dark:bg-cyan-500 dark:text-slate-950">
                                            Tombol Utama
                                        </span>
                                        <span class="rounded-lg bg-sky-50 px-2.5 py-1 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200/80 dark:bg-cyan-500/15 dark:text-cyan-300 dark:ring-cyan-500/30">
                                            Menu Aktif
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-medium text-slate-500 dark:text-slate-400">
                                        <span>Semantik Klinis Terkunci:</span>
                                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300">High-Alert</span>
                                        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">Verifikasi</span>
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">Verified</span>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            @foreach ($items as $item)
                                @php
                                    $def = $item['definition'];
                                    if ($activeGroup === TenantSettingGroup::UI && in_array($def->key, $uiColorKeys, true)) {
                                        continue;
                                    }
                                    $fieldName = $item['field_name'];
                                    $inputId = 'setting_' . $fieldName;
                                    $oldKey = 'values.' . $fieldName;
                                    $currentValue = old($oldKey, $item['value']);
                                @endphp
                                <div class="grid grid-cols-1 gap-3 py-4 first:pt-0 last:pb-0 md:grid-cols-12 md:items-start">
                                    <div class="md:col-span-5">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <label for="{{ $inputId }}" class="text-sm font-semibold text-slate-900 dark:text-white">
                                                {{ $def->label }}
                                            </label>
                                            @if ($item['is_overridden'])
                                                <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300">
                                                    Kustom RS
                                                </span>
                                            @else
                                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                                    Default
                                                </span>
                                            @endif
                                        </div>
                                        <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                                            {{ $def->description }}
                                        </p>
                                        <p class="mt-1 font-mono text-[11px] text-slate-400 dark:text-slate-500">
                                            {{ $def->key }}
                                        </p>
                                    </div>

                                    <div class="md:col-span-7">
                                        @if ($def->type === TenantSettingValueType::BOOLEAN)
                                            <input type="hidden" name="values[{{ $fieldName }}]" value="0">
                                            <label class="inline-flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5 dark:border-slate-700 dark:bg-slate-800/50">
                                                <input
                                                    id="{{ $inputId }}"
                                                    type="checkbox"
                                                    name="values[{{ $fieldName }}]"
                                                    value="1"
                                                    @checked(filter_var($currentValue, FILTER_VALIDATE_BOOLEAN))
                                                    class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-slate-600 dark:bg-slate-900"
                                                >
                                                <span class="text-sm font-medium text-slate-700 dark:text-slate-200">
                                                    Aktifkan kebijakan ini
                                                </span>
                                            </label>
                                        @elseif ($def->type === TenantSettingValueType::ENUM)
                                            <select
                                                id="{{ $inputId }}"
                                                name="values[{{ $fieldName }}]"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                            >
                                                @foreach ($def->options as $optValue => $optLabel)
                                                    <option value="{{ $optValue }}" @selected((string) $currentValue === (string) $optValue)>
                                                        {{ $optLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @elseif ($def->type === TenantSettingValueType::TEXT)
                                            <textarea
                                                id="{{ $inputId }}"
                                                name="values[{{ $fieldName }}]"
                                                rows="3"
                                                placeholder="{{ $def->placeholder ?? '' }}"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                            >{{ $currentValue }}</textarea>
                                        @elseif ($def->type === TenantSettingValueType::SECRET)
                                            <div class="space-y-2">
                                                <input
                                                    id="{{ $inputId }}"
                                                    type="password"
                                                    name="values[{{ $fieldName }}]"
                                                    value=""
                                                    autocomplete="new-password"
                                                    placeholder="{{ $item['has_secret'] ? '•••••••••••• (tersimpan terenkripsi — kosongkan jika tidak diubah)' : 'Masukkan secret baru...' }}"
                                                    class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 font-mono text-sm text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                >
                                                @if ($item['has_secret'])
                                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                                        <span class="inline-flex items-center gap-1 font-medium text-emerald-700 dark:text-emerald-400">
                                                            <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 00-4.5 4.5V9H5a2 2 0 00-2 2v6a2 2 0 002 2h10a2 2 0 002-2v-6a2 2 0 00-2-2h-.5V5.5A4.5 4.5 0 0010 1zm3 8V5.5a3 3 0 10-6 0V9h6z" clip-rule="evenodd" /></svg>
                                                            Secret tersimpan terenkripsi
                                                        </span>
                                                        <label class="inline-flex cursor-pointer items-center gap-1.5 text-rose-600 dark:text-rose-400">
                                                            <input
                                                                type="checkbox"
                                                                name="clear_secrets[]"
                                                                value="{{ $def->key }}"
                                                                class="h-3.5 w-3.5 rounded border-rose-300 text-rose-600 focus:ring-rose-500"
                                                            >
                                                            Hapus secret ini
                                                        </label>
                                                    </div>
                                                @endif
                                            </div>
                                        @elseif ($def->type === TenantSettingValueType::COLOR)
                                            <div class="flex items-center gap-2.5">
                                                <input
                                                    id="{{ $inputId }}"
                                                    type="color"
                                                    name="values[{{ $fieldName }}]"
                                                    value="{{ $currentValue }}"
                                                    class="h-10 w-14 cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-700 dark:bg-slate-950"
                                                >
                                                <span class="font-mono text-xs uppercase text-slate-600 dark:text-slate-300">{{ $currentValue }}</span>
                                            </div>
                                        @elseif ($def->type === TenantSettingValueType::INTEGER || $def->type === TenantSettingValueType::FLOAT)
                                            <div class="flex items-center gap-2">
                                                <input
                                                    id="{{ $inputId }}"
                                                    type="number"
                                                    step="{{ $def->type === TenantSettingValueType::FLOAT ? '0.1' : '1' }}"
                                                    name="values[{{ $fieldName }}]"
                                                    value="{{ $currentValue }}"
                                                    class="w-44 rounded-xl border border-slate-300 bg-white px-3.5 py-2 font-mono text-sm tabular-nums text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                                >
                                                @if ($def->unit)
                                                    <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $def->unit }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <input
                                                id="{{ $inputId }}"
                                                type="{{ $def->type === TenantSettingValueType::EMAIL ? 'email' : ($def->type === TenantSettingValueType::URL ? 'url' : 'text') }}"
                                                name="values[{{ $fieldName }}]"
                                                value="{{ $currentValue }}"
                                                placeholder="{{ $def->placeholder ?? '' }}"
                                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-sm text-slate-900 shadow-2xs focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                            >
                                        @endif

                                        @error($oldKey)
                                            <p class="mt-1 text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-slate-200/80 pt-4 dark:border-slate-800">
                            <x-ui.button type="submit" variant="primary">
                                Simpan Perubahan {{ $activeGroup->label() }}
                            </x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @endif

            {{-- Recent Audit Trail --}}
            <x-ui.card title="Riwayat Perubahan Pengaturan Terbaru" subtitle="Catatan append-only dari audit.audit_events (nilai secret otomatis disensor)">
                @if ($recentLogs->isEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada riwayat perubahan pengaturan pada tenant ini.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                            <thead>
                                <tr class="text-slate-500 dark:text-slate-400">
                                    <th class="py-2 pr-4 font-semibold">Waktu</th>
                                    <th class="py-2 pr-4 font-semibold">Aktor</th>
                                    <th class="py-2 pr-4 font-semibold">Aksi</th>
                                    <th class="py-2 font-semibold">Grup & Parameter Terdampak</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                                @foreach ($recentLogs as $log)
                                    @php
                                        $meta = is_string($log->metadata) ? (json_decode($log->metadata, true) ?: []) : (array) $log->metadata;
                                        $keys = $meta['changed_keys'] ?? $meta['reset_keys'] ?? [];
                                    @endphp
                                    <tr>
                                        <td class="whitespace-nowrap py-2.5 pr-4 font-mono tabular-nums text-slate-600 dark:text-slate-300">
                                            {{ \Illuminate\Support\Carbon::parse($log->occurred_at)->setTimezone($tenant?->timezone ?? 'Asia/Jakarta')->format('d/m/Y H:i:s') }}
                                        </td>
                                        <td class="whitespace-nowrap py-2.5 pr-4 font-medium text-slate-900 dark:text-white">
                                            {{ $log->actor_name ?? $log->actor_username ?? 'Sistem' }}
                                        </td>
                                        <td class="whitespace-nowrap py-2.5 pr-4">
                                            <span class="rounded-full px-2 py-0.5 font-mono text-[10px] font-semibold {{ str_ends_with($log->event_type, '.reset') ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-sky-100 text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300' }}">
                                                {{ str_ends_with($log->event_type, '.reset') ? 'RESET' : 'UPDATE' }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 text-slate-600 dark:text-slate-300">
                                            <span class="font-semibold uppercase">{{ $meta['group'] ?? '—' }}</span>:
                                            <span class="font-mono text-[11px]">{{ implode(', ', (array) $keys) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.card>
        </section>
    </div>

    {{-- Reset Confirmation Modal --}}
    @if (! $activeGroup->isReadOnly())
        <div
            x-show="resetModalOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
        >
            <div
                @click.outside="resetModalOpen = false"
                class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl dark:border-slate-800 dark:bg-slate-900"
            >
                <h3 class="text-base font-bold text-slate-900 dark:text-white">
                    Reset Grup {{ $activeGroup->label() }}?
                </h3>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">
                    Seluruh parameter kustom pada grup <strong>{{ $activeGroup->label() }}</strong> (termasuk secret pada grup ini bila ada) akan dikembalikan ke nilai default sistem.
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        @click="resetModalOpen = false"
                        class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Batal
                    </button>
                    <form method="POST" action="{{ route('admin.master.settings.reset-group', ['group' => $activeGroup->value]) }}">
                        @csrf
                        <button
                            type="submit"
                            class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700"
                        >
                            Ya, Reset ke Default
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
