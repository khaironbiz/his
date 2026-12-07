@extends('layouts.app')

@section('title', $scope->label().' — Detail SKU '.$item->sku)
@section('page_title', $scope->label().' — Detail & Edit Master SKU ('.$item->sku.')')

@section('content')
@php $isPharmacy = $scope->value === 'pharmacy'; @endphp
<div class="w-full space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route($routePrefix.'.index') }}"
           class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
            ← Kembali ke Master SKU
        </a>
        <div class="flex items-center gap-2">
            @if ($hasHistory)
                <x-ui.badge variant="warning">SKU & BASE UOM TERKUNCI (ADA TRANSAKSI)</x-ui.badge>
            @endif
            <x-ui.badge :variant="$item->is_active ? 'verified' : 'neutral'">
                {{ $item->is_active ? 'AKTIF' : 'NON-AKTIF' }}
            </x-ui.badge>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Master SKU">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    {{-- Panel 1: Edit Profil SKU --}}
    <x-ui.card title="Profil & Edit Master SKU" subtitle="Kode SKU dan Satuan Terkecil (Base UOM) otomatis terkunci jika item sudah memiliki transaksi PO/GRN/Stok.">
        <form method="POST" action="{{ route($routePrefix.'.update', $item) }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                        Kode SKU * @if ($hasHistory) <span class="text-amber-600">(Terkunci)</span> @endif
                    </label>
                    <input type="text" name="sku" required value="{{ old('sku', $item->sku) }}" @readonly($hasHistory)
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 read-only:bg-slate-100 read-only:text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:read-only:bg-slate-800">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Barang / SKU *</label>
                    <input type="text" name="name" required value="{{ old('name', $item->name) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                        Base UOM * @if ($hasHistory) <span class="text-amber-600">(Terkunci)</span> @endif
                    </label>
                    <input type="text" name="base_uom" required value="{{ old('base_uom', $item->base_uom) }}" @readonly($hasHistory)
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 read-only:bg-slate-100 read-only:text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:read-only:bg-slate-800">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kategori Barang</label>
                    <select name="item_category_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="">-- Tanpa Kategori --</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" @selected(old('item_category_id', (string) $item->item_category_id) === (string) $cat->id)>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kondisi Penyimpanan</label>
                    <select name="storage_condition" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @foreach ($storageConditions as $sc)
                            <option value="{{ $sc->value }}" @selected(old('storage_condition', $item->storage_condition ?? 'ambient') === $sc->value)>{{ $sc->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Min Stock</label>
                    <input type="number" step="0.01" min="0" name="min_stock" value="{{ old('min_stock', $item->min_stock) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Reorder Point (ROP)</label>
                    <input type="number" step="0.01" min="0" name="reorder_point" value="{{ old('reorder_point', $item->reorder_point) }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            </div>

            @if ($isPharmacy)
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Manufacturer / Produsen</label>
                        <select name="manufacturer_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <option value="">-- Pilih Manufacturer --</option>
                            @foreach ($manufacturers as $mfr)
                                <option value="{{ $mfr->id }}" @selected(old('manufacturer_id', (string) $item->manufacturer_id) === (string) $mfr->id)>{{ $mfr->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode KFA (POA/POV)</label>
                        <input type="text" name="kfa_code" value="{{ old('kfa_code', $item->kfa_code) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Golongan Obat BPOM</label>
                        <select name="drug_class" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <option value="">-- Pertahankan --</option>
                            @foreach ($drugClasses as $dc)
                                <option value="{{ $dc->value }}" @selected(old('drug_class', $kfaMeta['drug_class'] ?? '') === $dc->value)>{{ $dc->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Deskripsi / Spesifikasi</label>
                <input type="text" name="description" value="{{ old('description', $item->description) }}"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    Simpan Perubahan SKU
                </button>
            </div>
        </form>
    </x-ui.card>

    {{-- Panel 2: Multi-UOM (Konversi Satuan) --}}
    <x-ui.card title="Multi-UOM (Konversi Satuan terhadap {{ $item->base_uom }})" subtitle="Contoh: 1 BOX = 100 TAB, 1 STRIP = 10 TAB, atau 1 KARUNG = 25 KG.">
        <form method="POST" action="{{ route($routePrefix.'.uoms.store', $item) }}" class="mb-4 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3 dark:border-slate-800 dark:bg-slate-900/50 sm:grid-cols-6">
            @csrf
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Satuan Kemasan *</label>
                <input type="text" name="uom_name" required placeholder="BOX / STRIP / DUS / KARUNG"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Isi per {{ $item->base_uom }} *</label>
                <input type="number" step="0.0001" min="0.0001" name="conversion_factor" required placeholder="100"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div class="flex flex-col justify-center gap-1 text-xs text-slate-700 dark:text-slate-300 sm:col-span-2">
                <label class="inline-flex items-center gap-1.5">
                    <input type="checkbox" name="is_purchase_uom" value="1" class="rounded border-slate-300 text-sky-600">
                    <span>Satuan Beli Default (PO)</span>
                </label>
                <label class="inline-flex items-center gap-1.5">
                    <input type="checkbox" name="is_dispense_uom" value="1" class="rounded border-slate-300 text-sky-600">
                    <span>Satuan Distribusi Default</span>
                </label>
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    + Simpan UOM
                </button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">Satuan Kemasan</th>
                        <th class="py-2 pr-3 font-medium">Konversi ke Base UOM</th>
                        <th class="py-2 pr-3 font-medium">Peran Default</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($item->uoms as $uom)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $uom->uom_name }}</td>
                            <td class="py-2.5 pr-3 font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                1 {{ $uom->uom_name }} = <strong>{{ number_format((float) $uom->conversion_factor, 2, ',', '.') }}</strong> {{ $item->base_uom }}
                            </td>
                            <td class="py-2.5 pr-3">
                                @if ($uom->is_purchase_uom)
                                    <x-ui.badge variant="info">SATUAN BELI</x-ui.badge>
                                @endif
                                @if ($uom->is_dispense_uom)
                                    <x-ui.badge variant="verified">SATUAN DISTRIBUSI</x-ui.badge>
                                @endif
                                @if (! $uom->is_purchase_uom && ! $uom->is_dispense_uom)
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="py-2.5 text-right">
                                <form method="POST" action="{{ route($routePrefix.'.uoms.destroy', [$item, $uom]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-lg border border-rose-300 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-5 text-center text-slate-500">Belum ada konversi Multi-UOM untuk SKU ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Panel 3: Multi-Barcode Kemasan --}}
    <x-ui.card title="Multi-Barcode Kemasan" subtitle="Mendukung EAN-13, 2D Barcode BPOM (GS1 GTIN), Code 128, dan Barcode Internal dengan faktor konversi kemasan.">
        <form method="POST" action="{{ route($routePrefix.'.barcodes.store', $item) }}" class="mb-4 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3 dark:border-slate-800 dark:bg-slate-900/50 sm:grid-cols-6">
            @csrf
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nilai Barcode *</label>
                <input type="text" name="barcode_value" required placeholder="8991234567890"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Barcode *</label>
                <select name="barcode_type" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    @foreach ($barcodeTypes as $bt)
                        <option value="{{ $bt->value }}">{{ $bt->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Satuan Kemasan *</label>
                <input type="text" name="pack_uom" required value="{{ $item->base_uom }}" placeholder="BOX / STRIP"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Konversi ({{ $item->base_uom }}) *</label>
                <input type="number" step="0.01" min="0.01" name="conversion_factor" required value="1"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    + Tambah Barcode
                </button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">Nilai Barcode</th>
                        <th class="py-2 pr-3 font-medium">Tipe</th>
                        <th class="py-2 pr-3 font-medium">Kemasan & Konversi</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($item->barcodes as $bc)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $bc->barcode_value }}</td>
                            <td class="py-2.5 pr-3">{{ $bc->barcodeTypeLabel() }}</td>
                            <td class="py-2.5 pr-3 font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                1 {{ $bc->pack_uom }} = {{ number_format((float) $bc->conversion_factor, 2, ',', '.') }} {{ $item->base_uom }}
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$bc->is_active ? 'verified' : 'neutral'">
                                    {{ $bc->is_active ? 'AKTIF' : 'NON-AKTIF' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <form method="POST" action="{{ route($routePrefix.'.barcodes.toggle', [$item, $bc]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">
                                            {{ $bc->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route($routePrefix.'.barcodes.destroy', [$item, $bc]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-rose-300 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-5 text-center text-slate-500">Belum ada barcode kemasan untuk SKU ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
