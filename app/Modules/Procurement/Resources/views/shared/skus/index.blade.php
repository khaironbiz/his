@extends('layouts.app')

@section('title', $scope->label().' — Master SKU & Katalog Barang')
@section('page_title', $scope->label().' — Manajemen Master SKU, Multi-UOM & Multi-Barcode')

@section('content')
@php $isPharmacy = $scope->value === 'pharmacy'; @endphp
<div
    x-data="{
        showCreateModal: @js($errors->any()),
        autoSku: true,
        supplyType: @js($isPharmacy ? old('supply_type', 'obat') : $scope->allowedSupplyTypes()[0])
    }"
    @keydown.escape.window="showCreateModal = false"
    class="w-full space-y-5"
>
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

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route($routePrefix.'.index', array_filter(['q' => $search, 'category_id' => $activeCategoryId])) }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ empty($activeStatus) ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Semua Status
            </a>
            <a href="{{ route($routePrefix.'.index', array_filter(['q' => $search, 'category_id' => $activeCategoryId, 'status' => 'active'])) }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $activeStatus === 'active' ? 'bg-emerald-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Aktif
            </a>
            <a href="{{ route($routePrefix.'.index', array_filter(['q' => $search, 'category_id' => $activeCategoryId, 'status' => 'inactive'])) }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $activeStatus === 'inactive' ? 'bg-slate-700 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Non-Aktif
            </a>
            <a href="{{ route($categoryRoutePrefix.'.index') }}"
               class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                Kelola Kategori ({{ $categories->count() }})
            </a>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route($routePrefix.'.index') }}" class="flex flex-wrap items-center gap-2">
                @if ($activeStatus)
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <select name="category_id" onchange="this.form.submit()"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    <option value="">Semua Kategori</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->id }}" @selected($activeCategoryId === (string) $cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari SKU, nama, barcode..."
                       class="w-56 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                    Cari
                </button>
            </form>

            <button type="button" @click="showCreateModal = true"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-sky-700">
                + Tambah SKU Baru
            </button>
        </div>
    </div>

    <x-ui.card title="Daftar Master SKU — {{ $scope->label() }}" subtitle="Klik 'Detail & Edit' untuk mengelola profil SKU, konversi Multi-UOM, dan Multi-Barcode kemasan.">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">SKU & Nama Barang</th>
                        <th class="py-2.5 pr-3 font-medium">Kategori / Jenis</th>
                        <th class="py-2.5 pr-3 font-medium">Satuan & Multi-UOM</th>
                        <th class="py-2.5 pr-3 font-medium">Multi-Barcode</th>
                        <th class="py-2.5 pr-3 text-right font-medium">Min / ROP</th>
                        <th class="py-2.5 pr-3 font-medium">Status</th>
                        <th class="py-2.5 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($items as $item)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-2.5 pr-3">
                                <div class="font-mono text-[11px] font-semibold text-sky-700 dark:text-sky-400">{{ $item->sku }}</div>
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $item->name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ $item->storageConditionLabel() }}
                                    @if ($item->manufacturer)
                                        · Mfr: {{ $item->manufacturer->name }}
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 pr-3">
                                <div class="font-medium text-slate-800 dark:text-slate-200">{{ $item->category?->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $item->supplyTypeLabel() }}</div>
                            </td>
                            <td class="py-2.5 pr-3">
                                <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $item->base_uom }}</div>
                                @if ($item->uoms->isNotEmpty())
                                    <div class="mt-0.5 flex flex-wrap gap-1">
                                        @foreach ($item->uoms->take(3) as $uom)
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                1 {{ $uom->uom_name }}={{ number_format((float) $uom->conversion_factor, 0, ',', '.') }}
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-[11px] text-slate-400">Belum ada konversi</span>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                @if ($item->barcodes->isNotEmpty())
                                    <div>{{ $item->barcodes->first()->barcode_value }}</div>
                                    @if ($item->barcodes->count() > 1)
                                        <span class="text-[10px] text-sky-600 dark:text-sky-400">+{{ $item->barcodes->count() - 1 }} barcode</span>
                                    @endif
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                {{ number_format((float) $item->min_stock, 0, ',', '.') }} / {{ number_format((float) $item->reorder_point, 0, ',', '.') }}
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$item->is_active ? 'verified' : 'neutral'">
                                    {{ $item->is_active ? 'AKTIF' : 'NON-AKTIF' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route($routePrefix.'.show', $item) }}"
                                       class="rounded-lg bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-sky-700">
                                        Detail & Edit
                                    </a>
                                    <form method="POST" action="{{ route($routePrefix.'.toggle', $item) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                            {{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-500 dark:text-slate-400">
                                Belum ada Master SKU pada {{ $scope->label() }}. Klik "+ Tambah SKU Baru" untuk membuat katalog barang.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Modal Tambah SKU Baru --}}
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
        <div @click.outside="showCreateModal = false" class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex items-center justify-between border-b border-slate-200 pb-3 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Tambah Master SKU — {{ $scope->label() }}</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Kosongkan kode SKU untuk Auto-Generate format &lt;PREFIX&gt;-00001</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">✕</button>
            </div>

            <form method="POST" action="{{ route($routePrefix.'.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <div class="mb-1 flex items-center justify-between">
                            <label class="text-xs font-medium text-slate-700 dark:text-slate-300">Kode SKU</label>
                            <label class="inline-flex items-center gap-1 text-[11px] text-sky-700 dark:text-sky-400">
                                <input type="checkbox" x-model="autoSku" class="rounded border-slate-300 text-sky-600">
                                Auto
                            </label>
                        </div>
                        <input type="text" name="sku" :disabled="autoSku" :placeholder="autoSku ? 'Otomatis: PREFIX-00001' : 'Contoh: OBT-PCM500'"
                               value="{{ old('sku') }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 disabled:bg-slate-100 disabled:text-slate-400 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:disabled:bg-slate-800">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Barang / SKU *</label>
                        <input type="text" name="name" required value="{{ old('name') }}" placeholder="Nama lengkap item"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kategori Barang</label>
                        <select name="item_category_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <option value="">-- Tanpa Kategori --</option>
                            @foreach ($categories as $cat)
                                <option value="{{ $cat->id }}" @selected(old('item_category_id') === (string) $cat->id)>
                                    {{ $cat->name }} @if ($cat->sku_prefix) ({{ $cat->sku_prefix }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @if ($isPharmacy)
                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis Perbekalan *</label>
                            <select name="supply_type" x-model="supplyType" required
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                @foreach ($supplyTypes as $st)
                                    <option value="{{ $st->value }}">{{ $st->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="supply_type" value="{{ $scope->allowedSupplyTypes()[0] }}">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kondisi Penyimpanan</label>
                            <select name="storage_condition" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                @foreach ($storageConditions as $sc)
                                    <option value="{{ $sc->value }}">{{ $sc->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Satuan Terkecil (Base UOM) *</label>
                        <input type="text" name="base_uom" required value="{{ old('base_uom', $isPharmacy ? 'TAB' : 'PCS') }}" placeholder="TAB / PCS / GRAM"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                @if ($isPharmacy)
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Manufacturer / Produsen</label>
                            <select name="manufacturer_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="">-- Pilih Manufacturer --</option>
                                @foreach ($manufacturers as $mfr)
                                    <option value="{{ $mfr->id }}">{{ $mfr->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode KFA (POA/POV)</label>
                            <input type="text" name="kfa_code" value="{{ old('kfa_code') }}" placeholder="93xxxxxx"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kondisi Penyimpanan</label>
                            <select name="storage_condition" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                @foreach ($storageConditions as $sc)
                                    <option value="{{ $sc->value }}">{{ $sc->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div x-show="supplyType === 'obat'" class="rounded-xl border border-sky-200 bg-sky-50/50 p-3 dark:border-sky-500/30 dark:bg-sky-500/10">
                        <div class="mb-2 text-xs font-semibold text-sky-800 dark:text-sky-300">Komposisi Zat Aktif Utama (Wajib untuk Obat — Standar KFA BZA)</div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                            <input type="text" name="ingredients[0][substance_name]" :required="supplyType === 'obat'" placeholder="Nama Zat Aktif (mis. Paracetamol)"
                                   class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <input type="number" step="0.01" name="ingredients[0][strength_numerator_value]" placeholder="Kekuatan (mis. 500)"
                                   class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <input type="text" name="ingredients[0][strength_numerator_uom]" placeholder="Satuan (mis. mg)"
                                   class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Min Stock</label>
                        <input type="number" step="0.01" min="0" name="min_stock" value="{{ old('min_stock', 0) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Reorder Point (ROP)</label>
                        <input type="number" step="0.01" min="0" name="reorder_point" value="{{ old('reorder_point', 0) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Estimasi HPP / Avg Cost (Rp)</label>
                        <input type="number" step="0.01" min="0" name="avg_cost" value="{{ old('avg_cost', 0) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Deskripsi / Spesifikasi</label>
                    <input type="text" name="description" value="{{ old('description') }}" placeholder="Spesifikasi ukuran, kemasan, atau catatan"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <button type="button" @click="showCreateModal = false" class="rounded-lg border border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-300">
                        Batal
                    </button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                        Simpan Master SKU
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
