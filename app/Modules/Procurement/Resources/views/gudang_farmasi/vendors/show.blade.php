@extends('layouts.app')

@section('title', $roleLabel.' — Detail Pemasok '.$vendor->name)
@section('page_title', $roleLabel.' — Detail Pemasok (PBF) & Daftar Manufacturer')

@section('content')
<div class="w-full space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route($routePrefix.'.index') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            ← Kembali ke Daftar Pemasok
        </a>
        <div class="flex items-center gap-2">
            @php $licenseStatus = $vendor->licenseStatus(); @endphp
            @if ($licenseStatus === 'expired')
                <x-ui.badge variant="critical">IZIN PBF / CDOB KEDALUWARSA</x-ui.badge>
            @elseif ($licenseStatus === 'expiring')
                <x-ui.badge variant="warning">IZIN SEGERA HABIS (&le; 60 HARI)</x-ui.badge>
            @elseif ($licenseStatus === 'inactive')
                <x-ui.badge variant="neutral">NON-AKTIF</x-ui.badge>
            @else
                <x-ui.badge variant="verified">LEGALITAS AKTIF</x-ui.badge>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Pemasok">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    {{-- Section 1: Pemetaan Manufacturer yang Didistribusikan --}}
    <x-ui.card title="Manufacturer yang Didistribusikan oleh {{ $vendor->name }}" subtitle="Unit Pengadaan hanya dapat menerbitkan PO/SP untuk obat/alkes dari Manufacturer yang terdaftar aktif di bawah ini (Hard Block).">
        <form method="POST" action="{{ route($routePrefix.'.manufacturers.attach', $vendor) }}" class="mb-5 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 dark:border-slate-800 dark:bg-slate-900/50 md:grid-cols-6">
            @csrf
            <div class="md:col-span-2">
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Pilih Manufacturer *</label>
                <select name="manufacturer_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    <option value="">-- Pilih Produsen / Prinsipal --</option>
                    @foreach ($manufacturers as $mfr)
                        <option value="{{ $mfr->id }}">{{ $mfr->name }} ({{ $mfr->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Status Distribusi *</label>
                <select name="distribution_type" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    @foreach ($distributionTypes as $dt)
                        <option value="{{ $dt->value }}">{{ $dt->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Surat Penunjukan (LoA)</label>
                <input type="text" name="appointment_letter_number" placeholder="LOA-2026-001"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku Sampai</label>
                <input type="date" name="valid_until"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div class="flex flex-col justify-end gap-2">
                <label class="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="is_primary" value="1" class="rounded border-slate-300 text-sky-600">
                    <span>Distributor Utama ★</span>
                </label>
                <button type="submit" class="rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    + Petakan Manufacturer
                </button>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Diskon Kontrak (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="default_discount_pct" value="0"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Lead Time (Hari)</label>
                <input type="number" min="0" max="180" name="lead_time_days" placeholder="3"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div class="md:col-span-4">
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan Kemitraan</label>
                <input type="text" name="notes" placeholder="Khusus lini obat generik / cold chain"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">Manufacturer</th>
                        <th class="py-2 pr-3 font-medium">Jenis Distribusi</th>
                        <th class="py-2 pr-3 font-medium">No. LoA & Masa Berlaku</th>
                        <th class="py-2 pr-3 font-medium">Diskon / Lead Time</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($vendor->vendorManufacturers as $mapping)
                        <tr>
                            <td class="py-2.5 pr-3">
                                <div class="font-semibold text-slate-900 dark:text-white">
                                    {{ $mapping->manufacturer?->name ?? '-' }}
                                    @if ($mapping->is_primary)
                                        <span class="ml-1 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">UTAMA ★</span>
                                    @endif
                                </div>
                                <div class="font-mono text-[11px] text-slate-500">{{ $mapping->manufacturer?->code }}</div>
                            </td>
                            <td class="py-2.5 pr-3">{{ $mapping->distributionTypeLabel() }}</td>
                            <td class="py-2.5 pr-3 font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                <div>{{ $mapping->appointment_letter_number ?: '-' }}</div>
                                @if ($mapping->valid_until)
                                    <div class="text-slate-400">s/d {{ $mapping->valid_until->format('d/m/Y') }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                {{ number_format((float) $mapping->default_discount_pct, 2, ',', '.') }}%
                                · {{ $mapping->lead_time_days !== null ? $mapping->lead_time_days.' hr' : '-' }}
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$mapping->isCurrentlyValid() ? 'verified' : 'critical'">
                                    {{ $mapping->isCurrentlyValid() ? 'VALID' : 'TIDAK AKTIF / EXPIRED' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <form method="POST" action="{{ route($routePrefix.'.manufacturers.detach', [$vendor, $mapping->manufacturer_id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-300 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300 dark:hover:bg-rose-500/10">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-slate-500 dark:text-slate-400">
                                Pemasok ini belum dipetakan ke Manufacturer manapun. Tambahkan pemetaan di form atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Section 2: Edit Profil & Legalitas PBF --}}
    <x-ui.card title="Profil & Legalitas Pemasok ({{ $vendor->code }})" subtitle="Perbarui izin PBF/IPAK, CDOB, Apoteker Penanggung Jawab, kontak, dan rekening pembayaran">
        <form method="POST" action="{{ route($routePrefix.'.update', $vendor) }}" class="space-y-4">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode *</label>
                    <input type="text" name="code" required value="{{ old('code', $vendor->code) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Pemasok *</label>
                    <input type="text" name="name" required value="{{ old('name', $vendor->name) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe *</label>
                    <select name="type" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @foreach ($vendorTypes as $type)
                            <option value="{{ $type->value }}" @selected(old('type', $vendor->type) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Izin PBF / IPAK</label>
                    <input type="text" name="pbf_license_number" value="{{ old('pbf_license_number', $vendor->pbf_license_number) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Expired Izin PBF</label>
                    <input type="date" name="pbf_license_expired_at" value="{{ old('pbf_license_expired_at', $vendor->pbf_license_expired_at?->toDateString()) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Sertifikat CDOB</label>
                    <input type="text" name="cdob_certificate_number" value="{{ old('cdob_certificate_number', $vendor->cdob_certificate_number) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Expired CDOB</label>
                    <input type="date" name="cdob_expired_at" value="{{ old('cdob_expired_at', $vendor->cdob_expired_at?->toDateString()) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">APJ PBF</label>
                    <input type="text" name="pharmacist_name" value="{{ old('pharmacist_name', $vendor->pharmacist_name) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. SIPA APJ</label>
                    <input type="text" name="pharmacist_sipa" value="{{ old('pharmacist_sipa', $vendor->pharmacist_sipa) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">NPWP</label>
                    <input type="text" name="npwp" value="{{ old('npwp', $vendor->npwp) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">TOP (Hari)</label>
                    <input type="number" name="payment_term_days" min="0" max="365" value="{{ old('payment_term_days', $vendor->payment_term_days ?? 30) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    Simpan Perubahan Profil
                </button>
            </div>
        </form>
    </x-ui.card>
</div>
@endsection
