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
                {{-- SYSTEM READ-ONLY PANEL --}}
                <x-ui.card :title="$activeGroup->label()" :subtitle="$activeGroup->description()">
                    <div class="space-y-4">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                            Key berawalan <code class="font-mono font-semibold">license.*</code> dan <code class="font-mono font-semibold">system.*</code> dikunci oleh sistem dan tidak dapat diubah atau dihapus melalui halaman pengaturan ini.
                        </div>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div class="rounded-xl border border-slate-200/80 p-4 dark:border-slate-800">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Identitas Tenant Global</p>
                                <dl class="mt-3 space-y-2 text-sm">
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Kode Tenant</dt>
                                        <dd class="font-mono font-semibold text-slate-900 dark:text-white">{{ $tenant?->code ?? '—' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Nama Tenant</dt>
                                        <dd class="font-medium text-slate-900 dark:text-white">{{ $tenant?->name ?? '—' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Subdomain</dt>
                                        <dd class="font-mono text-slate-700 dark:text-slate-300">{{ $tenant?->subdomain ?? '—' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Zona Waktu</dt>
                                        <dd class="font-mono text-slate-700 dark:text-slate-300">{{ $tenant?->timezone ?? 'Asia/Jakarta' }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="rounded-xl border border-slate-200/80 p-4 dark:border-slate-800">
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Lisensi Resmi (yankep.or.id)</p>
                                    <span class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ ($licenseState['valid'] ?? false) ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300' }}">
                                        {{ ($licenseState['valid'] ?? false) ? 'AKTIF' : 'PERLU AKTIVASI' }}
                                    </span>
                                </div>
                                <dl class="mt-3 space-y-2 text-sm">
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Key Preview</dt>
                                        <dd class="font-mono text-xs text-slate-700 dark:text-slate-300">{{ $licenseState['key_preview'] ?? '—' }}</dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Kuota User Aktif</dt>
                                        <dd class="font-mono tabular-nums text-slate-900 dark:text-white">
                                            {{ $licenseState['active_users'] ?? 0 }} / {{ $licenseState['max_users'] ?? '∞' }}
                                        </dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-slate-500 dark:text-slate-400">Berlaku Hingga</dt>
                                        <dd class="font-mono tabular-nums text-slate-700 dark:text-slate-300">{{ $licenseState['valid_to'] ?? '—' }}</dd>
                                    </div>
                                </dl>
                                <div class="mt-4">
                                    <a
                                        href="{{ route('license.activate') }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-cyan-500 dark:text-slate-950 dark:hover:bg-cyan-400"
                                    >
                                        Kelola Lisensi di Halaman Aktivasi &rarr;
                                    </a>
                                </div>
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

                        <div class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            @foreach ($items as $item)
                                @php
                                    $def = $item['definition'];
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
