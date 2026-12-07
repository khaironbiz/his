@extends('layouts.app')

@section('title', $roleLabel.' — Master Pemasok (PBF)')
@section('page_title', $roleLabel.' — Master Pemasok (PBF) & Pemetaan Distributor Manufacturer')

@section('content')
<div
    x-data="{ showCreateModal: @js($errors->any()) }"
    @keydown.escape.window="showCreateModal = false"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Pemasok (PBF)">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route($routePrefix.'.index', array_filter(['q' => $search])) }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ empty($activeType) ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Semua Tipe
            </a>
            @foreach ($vendorTypes as $type)
                <a href="{{ route($routePrefix.'.index', array_filter(['type' => $type->value, 'q' => $search])) }}"
                   class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $activeType === $type->value ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                    {{ $type->shortLabel() }}
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route($routePrefix.'.index') }}" class="flex items-center gap-2">
                @if ($activeType)
                    <input type="hidden" name="type" value="{{ $activeType }}">
                @endif
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode, nama PBF, izin, kota..."
                       class="w-60 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                    Cari
                </button>
            </form>

            <button type="button" @click="showCreateModal = true"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-sky-700">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Tambah Pemasok (PBF)
            </button>
        </div>
    </div>

    <x-ui.card title="Daftar Pemasok / Pedagang Besar Farmasi (PBF)" subtitle="Setiap pemasok dapat menjadi distributor resmi untuk beberapa Manufacturer (Many-to-Many). Klik 'Kelola Manufacturer' untuk memetakan prinsipal.">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">Kode & Nama PBF</th>
                        <th class="py-2.5 pr-3 font-medium">Tipe</th>
                        <th class="py-2.5 pr-3 font-medium">Legalitas PBF / CDOB</th>
                        <th class="py-2.5 pr-3 font-medium">Manufacturer Didistribusikan</th>
                        <th class="py-2.5 pr-3 font-medium">TOP</th>
                        <th class="py-2.5 pr-3 font-medium">Status</th>
                        <th class="py-2.5 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($vendors as $vendor)
                        @php
                            $licenseStatus = $vendor->licenseStatus();
                            $activeMappings = $vendor->vendorManufacturers->where('is_active', true);
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-2.5 pr-3">
                                <div class="font-mono text-[11px] font-semibold text-sky-700 dark:text-sky-400">{{ $vendor->code }}</div>
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $vendor->name }}</div>
                                @if ($vendor->city || $vendor->pharmacist_name)
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ $vendor->city ?: '-' }}
                                        @if ($vendor->pharmacist_name)
                                            · APJ: {{ $vendor->pharmacist_name }}
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge variant="info">{{ $vendor->shortTypeLabel() }}</x-ui.badge>
                            </td>
                            <td class="py-2.5 pr-3">
                                <div class="font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                    Izin: {{ $vendor->pbf_license_number ?: '-' }}
                                    @if ($vendor->pbf_license_expired_at)
                                        <span class="text-slate-400">(s/d {{ $vendor->pbf_license_expired_at->format('d/m/Y') }})</span>
                                    @endif
                                </div>
                                <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                    CDOB: {{ $vendor->cdob_certificate_number ?: '-' }}
                                    @if ($vendor->cdob_expired_at)
                                        <span>(s/d {{ $vendor->cdob_expired_at->format('d/m/Y') }})</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 pr-3">
                                @if ($activeMappings->isEmpty())
                                    <span class="text-[11px] italic text-amber-600 dark:text-amber-400">Belum ada manufacturer</span>
                                @else
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($activeMappings->take(4) as $map)
                                            <span class="inline-flex items-center gap-1 rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                                {{ $map->manufacturer?->name ?? '-' }}
                                                @if ($map->is_primary)
                                                    <span class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400">★</span>
                                                @endif
                                            </span>
                                        @endforeach
                                        @if ($activeMappings->count() > 4)
                                            <span class="rounded-md bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">
                                                +{{ $activeMappings->count() - 4 }} lainnya
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                {{ (int) ($vendor->payment_term_days ?? 30) }} hari
                            </td>
                            <td class="py-2.5 pr-3">
                                @if ($licenseStatus === 'expired')
                                    <x-ui.badge variant="critical">IZIN EXPIRED</x-ui.badge>
                                @elseif ($licenseStatus === 'expiring')
                                    <x-ui.badge variant="warning">SEGERA HABIS</x-ui.badge>
                                @elseif ($licenseStatus === 'inactive')
                                    <x-ui.badge variant="neutral">NON-AKTIF</x-ui.badge>
                                @else
                                    <x-ui.badge variant="verified">AKTIF</x-ui.badge>
                                @endif
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route($routePrefix.'.show', $vendor) }}"
                                       class="rounded-lg bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-sky-700">
                                        Kelola Manufacturer ({{ $activeMappings->count() }})
                                    </a>
                                    <form method="POST" action="{{ route($routePrefix.'.toggle', $vendor) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                            {{ $vendor->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-500 dark:text-slate-400">
                                Belum ada data Pemasok (PBF). Klik "Tambah Pemasok (PBF)" untuk mendaftarkan pemasok baru.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Modal Tambah Pemasok (PBF) --}}
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
        <div @click.outside="showCreateModal = false" class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Tambah Pemasok / PBF Baru</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Lengkapi legalitas PBF/CDOB & pilih Manufacturer awal yang didistribusikan</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
            </div>

            <form method="POST" action="{{ route($routePrefix.'.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Pemasok *</label>
                        <input type="text" name="code" required value="{{ old('code') }}" placeholder="PBF-ENS01"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Pemasok / PBF *</label>
                        <input type="text" name="name" required value="{{ old('name') }}" placeholder="PT Enseval Putera Megatrading Tbk"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Pemasok *</label>
                        <select name="type" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            @foreach ($vendorTypes as $type)
                                <option value="{{ $type->value }}" @selected(old('type', 'pbf') === $type->value)>{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">NPWP</label>
                        <input type="text" name="npwp" value="{{ old('npwp') }}" placeholder="01.234.567.8-901.000"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Termin Pembayaran (TOP Hari)</label>
                        <input type="number" name="payment_term_days" min="0" max="365" value="{{ old('payment_term_days', 30) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Izin PBF / IPAK</label>
                        <input type="text" name="pbf_license_number" value="{{ old('pbf_license_number') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Masa Berlaku Izin PBF</label>
                        <input type="date" name="pbf_license_expired_at" value="{{ old('pbf_license_expired_at') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Sertifikat CDOB BPOM</label>
                        <input type="text" name="cdob_certificate_number" value="{{ old('cdob_certificate_number') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Masa Berlaku CDOB</label>
                        <input type="date" name="cdob_expired_at" value="{{ old('cdob_expired_at') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Apoteker Penanggung Jawab (APJ)</label>
                        <input type="text" name="pharmacist_name" value="{{ old('pharmacist_name') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. SIPA APJ</label>
                        <input type="text" name="pharmacist_sipa" value="{{ old('pharmacist_sipa') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kota</label>
                        <input type="text" name="city" value="{{ old('city') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Telepon</label>
                        <input type="text" name="phone" value="{{ old('phone') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">PIC / Sales</label>
                        <input type="text" name="contact_person_name" value="{{ old('contact_person_name') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                @if ($manufacturers->isNotEmpty())
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Manufacturer Awal yang Didistribusikan (Opsional — bisa ditambah detail di halaman Pemasok)</label>
                        <div class="grid max-h-36 grid-cols-1 gap-1.5 overflow-y-auto rounded-lg border border-slate-200 p-2.5 dark:border-slate-800 sm:grid-cols-2">
                            @foreach ($manufacturers as $mfr)
                                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" name="manufacturer_ids[]" value="{{ $mfr->id }}" class="rounded border-slate-300 text-sky-600">
                                    <span>{{ $mfr->name }} <span class="font-mono text-[10px] text-slate-400">({{ $mfr->code }})</span></span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <button type="button" @click="showCreateModal = false" class="rounded-lg border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-300">
                        Batal
                    </button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                        Simpan Pemasok
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
