@extends('layouts.app')

@section('title', 'Gudang Farmasi — Perbekalan & Stok')
@section('page_title', 'Gudang Farmasi — Daftar Perbekalan Farmasi (Obat, Alkes Habis Pakai, BMHP)')

@section('content')
@php
    $openItemModalOnError = $errors->hasAny([
        'sku', 'name', 'supply_type', 'base_uom', 'kfa_code', 'drug_class', 'default_route_snomed',
        'ingredients', 'ingredients.0.substance_name', 'ingredients.0.strength_numerator_value', 'ingredients.0.strength_numerator_uom',
        'barcodes', 'barcodes.0.barcode_value', 'barcodes.0.pack_uom', 'barcodes.0.conversion_factor',
    ]);
    $initialBarcodes = old('barcodes');
    if (! is_array($initialBarcodes)) {
        $initialBarcodes = [];
    } else {
        $initialBarcodes = array_values($initialBarcodes);
    }
    $openVendorModalOnError = ! $openItemModalOnError && $errors->hasAny(['code', 'type', 'npwp']);
    $initialIngredients = old('ingredients');
    if (! is_array($initialIngredients) || $initialIngredients === []) {
        $initialIngredients = [[
            'bza_concept_id' => '',
            'kfa_substance_code' => '',
            'substance_code' => '',
            'substance_name' => '',
            'strength_numerator_value' => '',
            'strength_numerator_uom' => 'mg',
            'strength_denominator_value' => '1',
            'strength_denominator_uom' => 'TAB',
            'is_active' => true,
            'bza_query' => '',
            'bza_results' => [],
            'bza_open' => false,
            'bza_loading' => false,
            'bza_searched' => false,
        ]];
    } else {
        $initialIngredients = array_map(static function (array $row): array {
            $code = (string) ($row['kfa_substance_code'] ?? '');
            $name = (string) ($row['substance_name'] ?? '');

            return array_merge($row, [
                'bza_concept_id' => (string) ($row['bza_concept_id'] ?? ''),
                'bza_query' => trim($code !== '' && $name !== '' ? "{$code} — {$name}" : $name),
                'bza_results' => [],
                'bza_open' => false,
                'bza_loading' => false,
                'bza_searched' => false,
            ]);
        }, array_values($initialIngredients));
    }
@endphp

<div
    x-data="{
        showItemModal: @js($openItemModalOnError),
        showVendorModal: @js($openVendorModalOnError),
        supplyType: @js(old('supply_type', 'obat')),
        bzaSearchUrl: @js($bzaSearchUrl),
        manufacturerSearchUrl: @js($manufacturerSearchUrl),
        manufacturerId: @js(old('manufacturer_id', '')),
        manufacturerQuery: @js(old('manufacturer_name', '')),
        manufacturerResults: [],
        manufacturerOpen: false,
        manufacturerLoading: false,
        manufacturerSearched: false,
        ingredients: @js(array_values($initialIngredients)),
        barcodes: @js($initialBarcodes),
        addBarcode() {
            this.barcodes.push({
                barcode_value: '',
                barcode_type: 'EAN13',
                pack_uom: 'BOX',
                conversion_factor: '1',
            });
        },
        removeBarcode(index) {
            this.barcodes.splice(index, 1);
        },
        async searchManufacturer() {
            const keyword = (this.manufacturerQuery || '').trim();
            this.manufacturerId = '';
            if (keyword.length < 3) {
                this.manufacturerResults = [];
                this.manufacturerOpen = false;
                this.manufacturerLoading = false;
                this.manufacturerSearched = false;
                return;
            }
            this.manufacturerLoading = true;
            this.manufacturerOpen = true;
            try {
                const res = await fetch(`${this.manufacturerSearchUrl}?q=${encodeURIComponent(keyword)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await res.json();
                this.manufacturerResults = Array.isArray(json.data) ? json.data : [];
                this.manufacturerSearched = true;
            } catch (e) {
                this.manufacturerResults = [];
                this.manufacturerSearched = true;
            } finally {
                this.manufacturerLoading = false;
            }
        },
        selectManufacturer(mfr) {
            this.manufacturerId = mfr.id;
            this.manufacturerQuery = mfr.name;
            this.manufacturerResults = [];
            this.manufacturerOpen = false;
            this.manufacturerSearched = false;
        },
        async searchBza(index) {
            const ing = this.ingredients[index];
            const keyword = (ing.bza_query || '').trim();
            if (keyword.length < 3) {
                ing.bza_results = [];
                ing.bza_open = false;
                ing.bza_loading = false;
                ing.bza_searched = false;
                return;
            }
            ing.bza_loading = true;
            ing.bza_open = true;
            try {
                const res = await fetch(`${this.bzaSearchUrl}?q=${encodeURIComponent(keyword)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await res.json();
                ing.bza_results = Array.isArray(json.data) ? json.data : [];
                ing.bza_searched = true;
            } catch (e) {
                ing.bza_results = [];
                ing.bza_searched = true;
            } finally {
                ing.bza_loading = false;
            }
        },
        selectBza(index, bza) {
            const ing = this.ingredients[index];
            ing.bza_concept_id = bza.id;
            ing.kfa_substance_code = bza.code;
            ing.substance_name = bza.display;
            ing.substance_code = bza.substance_code || '';
            ing.strength_numerator_uom = bza.default_uom || 'mg';
            ing.bza_query = `${bza.code} — ${bza.display}`;
            ing.bza_results = [];
            ing.bza_open = false;
            ing.bza_searched = false;
        },
        addIngredient() {
            this.ingredients.push({
                bza_concept_id: '',
                kfa_substance_code: '',
                substance_code: '',
                substance_name: '',
                strength_numerator_value: '',
                strength_numerator_uom: 'mg',
                strength_denominator_value: '1',
                strength_denominator_uom: 'TAB',
                is_active: true,
                bza_query: '',
                bza_results: [],
                bza_open: false,
                bza_loading: false,
                bza_searched: false,
            });
        },
        removeIngredient(index) {
            if (this.ingredients.length > 1) {
                this.ingredients.splice(index, 1);
            }
        }
    }"
    @keydown.escape.window="showItemModal = false; showVendorModal = false"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Gudang Farmasi">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    {{-- Toolbar: Filter Jenis + Tombol Modal Tambah Barang & Pemasok --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('gudang_farmasi.procurement.stock.index') }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ empty($activeSupplyType) ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Semua Perbekalan
            </a>
            @foreach ($supplyTypes as $type)
                <a href="{{ route('gudang_farmasi.procurement.stock.index', ['supply_type' => $type->value]) }}"
                   class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $activeSupplyType === $type->value ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                    {{ $type->label() }}
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span class="mr-2 hidden text-xs text-slate-500 xl:inline dark:text-slate-400">
                Gudang: <strong class="text-slate-900 dark:text-white">{{ $warehouse->name }}</strong>
            </span>
            <button
                type="button"
                @click="showVendorModal = true"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Tambah Pemasok
            </button>
            <button
                type="button"
                @click="showItemModal = true"
                data-testid="open-add-item-modal"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-sky-700"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Tambah Barang
            </button>
        </div>
    </div>

    {{-- Tabel Daftar Barang Perbekalan Farmasi --}}
    <x-ui.card title="Daftar Barang Perbekalan Farmasi" subtitle="Obat (dengan komposisi zat aktif standar KFA Kemenkes), Alat Kesehatan Habis Pakai, dan BMHP">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">SKU / Kode KFA</th>
                        <th class="py-2.5 pr-3 font-medium">Nama Barang</th>
                        <th class="py-2.5 pr-3 font-medium">Jenis</th>
                        <th class="py-2.5 pr-3 font-medium">Komposisi Zat Aktif (KFA BZA)</th>
                        <th class="py-2.5 pr-3 text-right font-medium">Total Stok</th>
                        <th class="py-2.5 pr-3 text-right font-medium">Harga Rata-rata</th>
                        <th class="py-2.5 font-medium">Batch & ED (FEFO)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($items as $item)
                        @php
                            $totalStock = (float) $item->batches->sum('qty_on_hand');
                            $kfa = $kfaCatalog[(string) $item->id] ?? null;
                        @endphp
                        <tr class="align-top hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pr-3 font-mono text-slate-700 dark:text-slate-300">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $item->sku }}</div>
                                @if ($item->kfa_code || ! empty($kfa['kfa_code']))
                                    <div class="mt-0.5 text-[11px] text-sky-600 dark:text-cyan-400">
                                        KFA: {{ $kfa['kfa_code'] ?? $item->kfa_code }}
                                        @if (! empty($kfa['kfa_type']))
                                            <span class="uppercase">({{ $kfa['kfa_type'] }})</span>
                                        @endif
                                    </div>
                                @endif
                                @if (! empty($kfa['kfa_pov_code']) && ($kfa['kfa_type'] ?? null) === 'poa')
                                    <div class="text-[10px] text-slate-400">POV: {{ $kfa['kfa_pov_code'] }}</div>
                                @endif
                                @if ($item->barcodes->isNotEmpty())
                                    <div class="mt-1 space-y-0.5">
                                        @foreach ($item->barcodes->take(2) as $bc)
                                            <div class="text-[10px] text-slate-500 dark:text-slate-400">
                                                <span class="rounded bg-slate-100 px-1 py-0.5 font-mono text-[9px] dark:bg-slate-800">{{ $bc->barcode_type?->value ?? 'EAN13' }}</span>
                                                {{ $bc->barcode_value }}
                                                <span class="text-slate-400">({{ $bc->pack_uom }} &times;{{ rtrim(rtrim(number_format((float) $bc->conversion_factor, 2, '.', ''), '0'), '.') }})</span>
                                            </div>
                                        @endforeach
                                        @if ($item->barcodes->count() > 2)
                                            <div class="text-[10px] text-slate-400">+{{ $item->barcodes->count() - 2 }} barcode lainnya</div>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 pr-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $item->name }}</div>
                                @php $mfrDisplay = $item->manufacturer?->name ?? ($kfa['manufacturer_name'] ?? null); @endphp
                                @if ($mfrDisplay || ! empty($kfa['nie_bpom']))
                                    <div class="mt-0.5 text-[11px] text-slate-500">
                                        {{ $mfrDisplay ?? '' }}
                                        @if (! empty($kfa['nie_bpom']))
                                            · NIE: <span class="font-mono">{{ $kfa['nie_bpom'] }}</span>
                                        @endif
                                    </div>
                                @endif
                                @if ($kfa)
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @if (! empty($kfa['drug_class_label']))
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $kfa['drug_class_badge'] ?? 'bg-slate-100 text-slate-700' }}">
                                                {{ $kfa['drug_class_label'] }}
                                            </span>
                                        @endif
                                        @if (! empty($kfa['is_fornas']))
                                            <x-ui.badge variant="success">FORNAS</x-ui.badge>
                                        @endif
                                        @if (! empty($kfa['is_formularium_rs']))
                                            <x-ui.badge variant="primary">FORM-RS</x-ui.badge>
                                        @endif
                                        @if ($kfa['is_high_alert'])
                                            <x-ui.badge variant="critical">HIGH-ALERT</x-ui.badge>
                                        @endif
                                        @if ($kfa['is_lasa'])
                                            <x-ui.badge variant="warning">LASA</x-ui.badge>
                                        @endif
                                        @if ($kfa['is_narcotic'])
                                            <x-ui.badge variant="critical">NARKOTIKA</x-ui.badge>
                                        @endif
                                        @if ($kfa['is_psychotropic'])
                                            <x-ui.badge variant="warning">PSIKOTROPIKA</x-ui.badge>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 pr-3">
                                <x-ui.badge :variant="$item->supply_type === 'obat' ? 'primary' : 'neutral'">
                                    {{ $item->supplyTypeLabel() }}
                                </x-ui.badge>
                                @if (! empty($kfa['kfa_dosage_form_code']) || ! empty($kfa['dosage_form']))
                                    <div class="mt-1 font-mono text-[10px] text-slate-500">
                                        {{ $kfa['dosage_form'] ?? '' }}
                                        @if (! empty($kfa['kfa_dosage_form_code']))
                                            ({{ $kfa['kfa_dosage_form_code'] }})
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 pr-3">
                                @if ($kfa && ! empty($kfa['ingredients']))
                                    <ul class="space-y-1">
                                        @foreach ($kfa['ingredients'] as $ing)
                                            <li class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-700 dark:text-slate-300">
                                                <span class="font-medium text-slate-900 dark:text-white">{{ $ing['substance_name'] }}</span>
                                                @if (! empty($ing['formatted_strength']))
                                                    <span class="rounded bg-sky-50 px-1.5 py-0.5 font-mono text-[10px] tabular-nums text-sky-700 dark:bg-sky-500/15 dark:text-cyan-300">
                                                        {{ $ing['formatted_strength'] }}
                                                    </span>
                                                @endif
                                                @if (! empty($ing['kfa_substance_code']))
                                                    <span class="font-mono text-[10px] text-slate-400">[BZA: {{ $ing['kfa_substance_code'] }}]</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-3 pr-3 text-right font-mono tabular-nums {{ $totalStock <= $item->min_stock ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                                {{ number_format($totalStock, 2, ',', '.') }} {{ $item->base_uom }}
                                <div class="text-[10px] font-normal text-slate-400">Min: {{ number_format((float) $item->min_stock, 0, ',', '.') }}</div>
                            </td>
                            <td class="py-3 pr-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                Rp {{ number_format((float) $item->avg_cost, 2, ',', '.') }}
                            </td>
                            <td class="py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @forelse ($item->batches as $batch)
                                        <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                            {{ $batch->batch_number }} · {{ number_format((float) $batch->qty_on_hand, 0, ',', '.') }}
                                            @if ($batch->expired_date)
                                                (ED {{ $batch->expired_date->format('d/m/Y') }})
                                            @endif
                                        </span>
                                    @empty
                                        <span class="text-slate-400">Belum ada batch</span>
                                    @endforelse
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-500">
                                Belum ada data perbekalan farmasi. Klik tombol <strong>+ Tambah Barang</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Tabel Mutasi Kartu Stok Terbaru --}}
    <x-ui.card title="Mutasi Kartu Stok Terbaru" subtitle="Riwayat penerimaan (IN_GRN), pengeluaran FEFO, dan penyesuaian opname (OPNAME)">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">Waktu</th>
                        <th class="py-2 pr-3 font-medium">Barang</th>
                        <th class="py-2 pr-3 font-medium">Batch</th>
                        <th class="py-2 pr-3 font-medium">Jenis Mutasi</th>
                        <th class="py-2 text-right font-medium">Perubahan Qty</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($recentMovements as $mv)
                        <tr>
                            <td class="py-2 pr-3 font-mono text-slate-500">{{ $mv->created_at?->format('d M Y H:i') }}</td>
                            <td class="py-2 pr-3 font-medium text-slate-900 dark:text-white">{{ $mv->item?->name ?? '-' }}</td>
                            <td class="py-2 pr-3 font-mono text-slate-600 dark:text-slate-300">{{ $mv->batch?->batch_number ?? '-' }}</td>
                            <td class="py-2 pr-3"><x-ui.badge variant="neutral">{{ $mv->movement_type }}</x-ui.badge></td>
                            <td class="py-2 text-right font-mono tabular-nums {{ $mv->qty_change >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $mv->qty_change >= 0 ? '+' : '' }}{{ number_format((float) $mv->qty_change, 2, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-4 text-center text-slate-500">Belum ada mutasi stok.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- MODAL: Tambah Barang Perbekalan Farmasi (dengan Komposisi Standar KFA untuk Obat) --}}
    <div
        x-show="showItemModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
        @click.self="showItemModal = false"
    >
        <div class="flex max-h-[90vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Barang Perbekalan Farmasi</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Untuk jenis <strong>Obat</strong>, wajib lengkapi komposisi zat aktif sesuai standar KFA Kemenkes (BZA).</p>
                </div>
                <button type="button" @click="showItemModal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" action="{{ route('gudang_farmasi.procurement.items.store') }}" class="flex-1 overflow-y-auto p-5 space-y-5">
                @csrf

                {{-- Identitas Dasar Barang --}}
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis Perbekalan *</label>
                        <select name="supply_type" x-model="supplyType" required
                                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            @foreach ($supplyTypes as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">SKU / Kode Barang *</label>
                        <input type="text" name="sku" value="{{ old('sku') }}" required placeholder="OBT-COAMOX625"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Satuan Terkecil *</label>
                        <input type="text" name="base_uom" value="{{ old('base_uom', 'TAB') }}" required placeholder="TAB / CAP / PCS / VIAL"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Barang Perbekalan *</label>
                        <input type="text" name="name" value="{{ old('name') }}" required placeholder="Co-Amoxiclav 625mg Kaplet Salut Selaput"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode KFA Produk</label>
                        <input type="text" name="kfa_code" value="{{ old('kfa_code') }}" placeholder="92000512 / 93001234"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Stok Minimum</label>
                        <input type="number" step="0.01" min="0" name="min_stock" value="{{ old('min_stock', 10) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Reorder Point</label>
                        <input type="number" step="0.01" min="0" name="reorder_point" value="{{ old('reorder_point', 25) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Harga Estimasi (Rp)</label>
                        <input type="number" step="0.01" min="0" name="avg_cost" value="{{ old('avg_cost', 0) }}"
                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    </div>
                    <div class="relative sm:col-span-3" @click.outside="manufacturerOpen = false">
                        <input type="hidden" name="manufacturer_id" x-model="manufacturerId">
                        <div class="mb-1 flex items-center justify-between">
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Manufacturer / Produsen (min. 3 huruf)</label>
                            <a href="{{ route('gudang_farmasi.procurement.manufacturers.index') }}" target="_blank" class="text-[11px] font-medium text-sky-600 hover:underline dark:text-cyan-400">
                                Kelola Manufacturer &nearr;
                            </a>
                        </div>
                        <div class="relative">
                            <input type="text"
                                   name="manufacturer_name"
                                   x-model="manufacturerQuery"
                                   @input.debounce.250ms="searchManufacturer()"
                                   @focus="if (manufacturerResults.length > 0) manufacturerOpen = true"
                                   autocomplete="off"
                                   placeholder="Ketik min. 3 huruf nama/kode manufacturer (mis. sanbe, kimia, kalbe)..."
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <span x-show="manufacturerLoading" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-[10px] text-sky-500">Mencari...</span>
                        </div>
                        <p x-show="manufacturerQuery.trim().length > 0 && manufacturerQuery.trim().length < 3" class="mt-1 text-[10px] text-amber-600 dark:text-amber-400">
                            Ketik minimal 3 huruf untuk mencari manufacturer dari API.
                        </p>
                        <div x-show="manufacturerOpen && !manufacturerLoading" x-cloak
                             class="absolute right-0 left-0 z-30 mt-1 max-h-44 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <template x-for="mfr in manufacturerResults" :key="mfr.id">
                                <button type="button" @click="selectManufacturer(mfr)"
                                        class="flex w-full cursor-pointer items-center justify-between gap-2 border-b border-slate-100 px-3 py-2 text-left text-xs hover:bg-sky-50 last:border-b-0 dark:border-slate-800 dark:hover:bg-sky-500/10">
                                    <div>
                                        <span class="font-mono font-semibold text-sky-700 dark:text-cyan-400" x-text="mfr.code"></span>
                                        <span class="mx-1 text-slate-400">—</span>
                                        <span class="font-medium text-slate-900 dark:text-white" x-text="mfr.name"></span>
                                    </div>
                                    <span class="text-[10px] text-slate-400" x-text="mfr.type_label"></span>
                                </button>
                            </template>
                            <div x-show="manufacturerSearched && manufacturerResults.length === 0" class="px-3 py-2 text-xs text-slate-500">
                                Tidak ditemukan manufacturer untuk kata kunci tersebut.
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Section Khusus Obat: Standar KFA Kemenkes & Komposisi Zat Aktif (BZA) --}}
                <div x-show="supplyType === 'obat'" class="space-y-4 rounded-xl border border-sky-200/80 bg-sky-50/40 p-4 dark:border-sky-500/30 dark:bg-sky-500/5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-sky-900 dark:text-cyan-300">Standar KFA Kemenkes &amp; Komposisi Zat Aktif (BZA)</h4>
                            <p class="text-[11px] text-slate-600 dark:text-slate-400">Otomatis tersinkronisasi ke Master Obat Farmasi &amp; Allergy CDS / FHIR Medication.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">Tipe Kode KFA</label>
                            <select name="kfa_type" :disabled="supplyType !== 'obat'"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="pov" @selected(old('kfa_type', 'pov') === 'pov')>POV (Produk Obat Virtual)</option>
                                <option value="poa" @selected(old('kfa_type') === 'poa')>POA (Produk Obat Aktual)</option>
                                <option value="bza" @selected(old('kfa_type') === 'bza')>BZA (Bahan Zat Aktif)</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">Kode KFA POV (jika POA)</label>
                            <input type="text" name="kfa_pov_code" value="{{ old('kfa_pov_code') }}" :disabled="supplyType !== 'obat'" placeholder="92000512"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">Bentuk Sediaan (FHIR)</label>
                            <select name="dosage_form" :disabled="supplyType !== 'obat'"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="TAB" @selected(old('dosage_form', 'TAB') === 'TAB')>TAB — Tablet</option>
                                <option value="CAP" @selected(old('dosage_form') === 'CAP')>CAP — Kapsul</option>
                                <option value="SYR" @selected(old('dosage_form') === 'SYR')>SYR — Sirup</option>
                                <option value="VIAL" @selected(old('dosage_form') === 'VIAL')>VIAL — Vial Injeksi</option>
                                <option value="AMP" @selected(old('dosage_form') === 'AMP')>AMP — Ampul</option>
                                <option value="BTL" @selected(old('dosage_form') === 'BTL')>BTL — Botol</option>
                                <option value="TUBE" @selected(old('dosage_form') === 'TUBE')>TUBE — Salep / Krim</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">Kode Sediaan KFA</label>
                            <input type="text" name="kfa_dosage_form_code" value="{{ old('kfa_dosage_form_code', 'BS066') }}" :disabled="supplyType !== 'obat'" placeholder="BS066 / BS019"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">Golongan Obat (BPOM)</label>
                            <select name="drug_class" :disabled="supplyType !== 'obat'"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                @foreach ($drugClasses as $dc)
                                    <option value="{{ $dc->value }}" @selected(old('drug_class', 'KERAS') === $dc->value)>{{ $dc->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">Rute Default (SNOMED-CT)</label>
                            <select name="default_route_snomed" :disabled="supplyType !== 'obat'"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="">— Opsional —</option>
                                @foreach ($medicationRoutes as $route)
                                    <option value="{{ $route->snomedCode() }}" @selected(old('default_route_snomed') === $route->snomedCode())>
                                        {{ $route->labelId() }} ({{ $route->snomedCode() }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-4">
                            <label class="mb-1 block text-[11px] font-medium text-slate-700 dark:text-slate-300">NIE BPOM</label>
                            <input type="text" name="nie_bpom" value="{{ old('nie_bpom') }}" :disabled="supplyType !== 'obat'" placeholder="DKL9922229109A1"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4 text-xs text-slate-700 dark:text-slate-300">
                        <label class="inline-flex items-center gap-1.5">
                            <input type="hidden" name="is_generic" value="0" :disabled="supplyType !== 'obat'">
                            <input type="checkbox" name="is_generic" value="1" @checked(old('is_generic', true)) :disabled="supplyType !== 'obat'" class="rounded border-slate-300">
                            Generik
                        </label>
                        <label class="inline-flex items-center gap-1.5 text-emerald-700 dark:text-emerald-300">
                            <input type="hidden" name="is_fornas" value="0" :disabled="supplyType !== 'obat'">
                            <input type="checkbox" name="is_fornas" value="1" @checked(old('is_fornas', false)) :disabled="supplyType !== 'obat'" class="rounded border-emerald-300">
                            Fornas (JKN/BPJS)
                        </label>
                        <label class="inline-flex items-center gap-1.5 text-sky-700 dark:text-cyan-300">
                            <input type="hidden" name="is_formularium_rs" value="0" :disabled="supplyType !== 'obat'">
                            <input type="checkbox" name="is_formularium_rs" value="1" @checked(old('is_formularium_rs', true)) :disabled="supplyType !== 'obat'" class="rounded border-sky-300">
                            Formularium RS
                        </label>
                        <label class="inline-flex items-center gap-1.5 text-rose-700 dark:text-rose-300">
                            <input type="checkbox" name="is_high_alert" value="1" @checked(old('is_high_alert')) :disabled="supplyType !== 'obat'" class="rounded border-rose-300">
                            High-Alert
                        </label>
                        <label class="inline-flex items-center gap-1.5 text-amber-700 dark:text-amber-300">
                            <input type="checkbox" name="is_lasa" value="1" @checked(old('is_lasa')) :disabled="supplyType !== 'obat'" class="rounded border-amber-300">
                            LASA
                        </label>
                        <label class="inline-flex items-center gap-1.5">
                            <input type="checkbox" name="is_narcotic" value="1" @checked(old('is_narcotic')) :disabled="supplyType !== 'obat'" class="rounded border-slate-300">
                            Narkotika
                        </label>
                        <label class="inline-flex items-center gap-1.5">
                            <input type="checkbox" name="is_psychotropic" value="1" @checked(old('is_psychotropic')) :disabled="supplyType !== 'obat'" class="rounded border-slate-300">
                            Psikotropika
                        </label>
                    </div>

                    {{-- Repeater Komposisi Zat Aktif (BZA) --}}
                    <div class="space-y-2 border-t border-sky-200/70 pt-3 dark:border-sky-500/20">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">Komposisi Zat Aktif (KFA BZA) *</span>
                                <a href="{{ route('master.kfa_substances.index') }}" target="_blank" class="text-[11px] font-medium text-sky-600 hover:underline dark:text-cyan-400">
                                    Kelola Master BZA &nearr;
                                </a>
                            </div>
                            <button
                                type="button"
                                @click="addIngredient()"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-sky-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-sky-700 hover:bg-sky-50 dark:border-sky-500/40 dark:bg-slate-900 dark:text-cyan-300"
                            >
                                + Tambah Zat Aktif
                            </button>
                        </div>

                        <template x-for="(ing, idx) in ingredients" :key="idx">
                            <div class="space-y-2 rounded-lg border border-slate-200 bg-white p-2.5 dark:border-slate-800 dark:bg-slate-950">
                                <div class="relative" @click.outside="ing.bza_open = false">
                                    <input type="hidden"
                                           :name="`ingredients[${idx}][bza_concept_id]`"
                                           x-model="ing.bza_concept_id"
                                           :disabled="supplyType !== 'obat'">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label class="text-[10px] font-medium text-slate-500">Cari Master BZA (min. 3 huruf):</label>
                                        <div class="relative flex-1">
                                            <input
                                                type="text"
                                                x-model="ing.bza_query"
                                                @input.debounce.250ms="searchBza(idx)"
                                                @focus="if (ing.bza_results.length > 0) ing.bza_open = true"
                                                :disabled="supplyType !== 'obat'"
                                                autocomplete="off"
                                                placeholder="Ketik min. 3 huruf nama/kode BZA (mis. par, amox, 910)..."
                                                class="w-full rounded border border-slate-300 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                                            >
                                            <span x-show="ing.bza_loading" class="pointer-events-none absolute top-1/2 right-2.5 -translate-y-1/2 text-[10px] text-sky-500">
                                                Mencari...
                                            </span>
                                        </div>
                                    </div>
                                    <p x-show="ing.bza_query.trim().length > 0 && ing.bza_query.trim().length < 3" class="mt-1 text-[10px] text-amber-600 dark:text-amber-400">
                                        Ketik minimal 3 huruf untuk mencari zat aktif BZA dari API.
                                    </p>
                                    <div
                                        x-show="ing.bza_open && !ing.bza_loading"
                                        x-cloak
                                        class="absolute right-0 left-0 z-30 mt-1 max-h-48 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900"
                                    >
                                        <template x-for="bza in ing.bza_results" :key="bza.id">
                                            <button
                                                type="button"
                                                @click="selectBza(idx, bza)"
                                                class="flex w-full cursor-pointer items-center justify-between gap-2 border-b border-slate-100 px-3 py-2 text-left text-xs hover:bg-sky-50 last:border-b-0 dark:border-slate-800 dark:hover:bg-sky-500/10"
                                            >
                                                <div>
                                                    <span class="font-mono font-semibold text-sky-700 dark:text-cyan-400" x-text="bza.code"></span>
                                                    <span class="mx-1 text-slate-400">—</span>
                                                    <span class="font-medium text-slate-900 dark:text-white" x-text="bza.display"></span>
                                                </div>
                                                <div class="flex items-center gap-1.5 text-[10px]">
                                                    <span x-show="bza.substance_code" class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-slate-600 dark:bg-slate-800 dark:text-slate-300" x-text="bza.substance_code"></span>
                                                    <span class="font-mono text-slate-400" x-text="bza.default_uom"></span>
                                                </div>
                                            </button>
                                        </template>
                                        <div x-show="ing.bza_searched && ing.bza_results.length === 0" class="px-3 py-2 text-xs text-slate-500">
                                            Tidak ditemukan zat aktif BZA untuk kata kunci tersebut.
                                        </div>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                <div class="sm:col-span-2">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Kode KFA BZA</label>
                                    <input type="text"
                                           :name="`ingredients[${idx}][kfa_substance_code]`"
                                           x-model="ing.kfa_substance_code"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="91000018"
                                           class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Nama Zat Aktif *</label>
                                    <input type="text"
                                           :name="`ingredients[${idx}][substance_name]`"
                                           x-model="ing.substance_name"
                                           :required="supplyType === 'obat'"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="Amoxicillin Trihydrate"
                                           class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Kode CDS Alergi</label>
                                    <input type="text"
                                           :name="`ingredients[${idx}][substance_code]`"
                                           x-model="ing.substance_code"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="PENICILLIN"
                                           class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-1">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Kekuatan *</label>
                                    <input type="number" step="0.0001" min="0.0001"
                                           :name="`ingredients[${idx}][strength_numerator_value]`"
                                           x-model="ing.strength_numerator_value"
                                           :required="supplyType === 'obat'"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="500"
                                           class="w-full rounded border border-slate-300 bg-white px-1.5 py-1 text-right font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-1">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Satuan *</label>
                                    <input type="text"
                                           :name="`ingredients[${idx}][strength_numerator_uom]`"
                                           x-model="ing.strength_numerator_uom"
                                           :required="supplyType === 'obat'"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="mg"
                                           class="w-full rounded border border-slate-300 bg-white px-1.5 py-1 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-1">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Per</label>
                                    <input type="number" step="0.01" min="0.01"
                                           :name="`ingredients[${idx}][strength_denominator_value]`"
                                           x-model="ing.strength_denominator_value"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="1"
                                           class="w-full rounded border border-slate-300 bg-white px-1.5 py-1 text-right font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="sm:col-span-1">
                                    <label class="mb-0.5 block text-[10px] text-slate-500">Denom</label>
                                    <input type="text"
                                           :name="`ingredients[${idx}][strength_denominator_uom]`"
                                           x-model="ing.strength_denominator_uom"
                                           :disabled="supplyType !== 'obat'"
                                           placeholder="TAB"
                                           class="w-full rounded border border-slate-300 bg-white px-1.5 py-1 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                                <div class="flex items-end justify-end sm:col-span-1">
                                    <button
                                        type="button"
                                        @click="removeIngredient(idx)"
                                        :disabled="ingredients.length <= 1"
                                        class="rounded border border-rose-200 px-2 py-1 text-[11px] font-medium text-rose-600 hover:bg-rose-50 disabled:opacity-40 dark:border-rose-500/30 dark:text-rose-400"
                                        title="Hapus zat aktif"
                                    >
                                        Hapus
                                    </button>
                                </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Section Multi-Barcode Kemasan (EAN-13 / 2D Barcode BPOM GS1 GTIN) --}}
                <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-900/50">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-slate-800 dark:text-slate-200">Multi-Barcode Kemasan &amp; Konversi UOM (Opsional)</h4>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Mendukung EAN-13, 2D Barcode BPOM (GS1 DataMatrix GTIN), Code 128, dan barcode internal dengan konversi ke satuan dasar.</p>
                        </div>
                        <button
                            type="button"
                            @click="addBarcode()"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
                        >
                            + Tambah Barcode
                        </button>
                    </div>

                    <template x-if="barcodes.length === 0">
                        <p class="text-[11px] text-slate-400 italic">Belum ada barcode kemasan ditambahkan.</p>
                    </template>

                    <template x-for="(bc, bIdx) in barcodes" :key="bIdx">
                        <div class="grid grid-cols-1 gap-2 rounded-lg border border-slate-200 bg-white p-2.5 sm:grid-cols-12 dark:border-slate-800 dark:bg-slate-950">
                            <div class="sm:col-span-4">
                                <label class="mb-0.5 block text-[10px] text-slate-500">Nilai Barcode / GTIN *</label>
                                <input type="text"
                                       :name="`barcodes[${bIdx}][barcode_value]`"
                                       x-model="bc.barcode_value"
                                       required
                                       placeholder="8991234567890"
                                       class="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="mb-0.5 block text-[10px] text-slate-500">Tipe Barcode</label>
                                <select :name="`barcodes[${bIdx}][barcode_type]`"
                                        x-model="bc.barcode_type"
                                        class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    @foreach ($barcodeTypes as $bt)
                                        <option value="{{ $bt->value }}">{{ $bt->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-0.5 block text-[10px] text-slate-500">Satuan Kemasan *</label>
                                <input type="text"
                                       :name="`barcodes[${bIdx}][pack_uom]`"
                                       x-model="bc.pack_uom"
                                       required
                                       placeholder="BOX / STRIP"
                                       class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-0.5 block text-[10px] text-slate-500">Konversi ke Base *</label>
                                <input type="number" step="0.01" min="0.01"
                                       :name="`barcodes[${bIdx}][conversion_factor]`"
                                       x-model="bc.conversion_factor"
                                       required
                                       placeholder="100"
                                       class="w-full rounded border border-slate-300 bg-white px-2 py-1 text-right font-mono text-xs tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div class="flex items-end justify-end sm:col-span-1">
                                <button
                                    type="button"
                                    @click="removeBarcode(bIdx)"
                                    class="rounded border border-rose-200 px-2 py-1 text-[11px] font-medium text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:text-rose-400"
                                >
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" @click="showItemModal = false"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                        Batal
                    </button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                        Simpan Perbekalan Farmasi
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL: Tambah Pemasok / PBF --}}
    <div
        x-show="showVendorModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
        @click.self="showVendorModal = false"
    >
        <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Pemasok / PBF</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">PBF Obat, Distributor Alkes Habis Pakai, atau BMHP.</p>
                </div>
                <button type="button" @click="showVendorModal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('gudang_farmasi.procurement.vendors.store') }}" class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Pemasok *</label>
                    <input type="text" name="code" value="{{ old('code') }}" required placeholder="PBF-KF01"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kategori Pemasok *</label>
                    <select name="type" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="pbf">PBF (Pedagang Besar Farmasi)</option>
                        <option value="alkes">Distributor Alkes &amp; BMHP</option>
                        <option value="general">Umum</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Pemasok *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="PT Kimia Farma Trading & Distribution"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">NPWP (Opsional)</label>
                    <input type="text" name="npwp" value="{{ old('npwp') }}" placeholder="01.234.567.8-901.000"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 sm:col-span-2">
                    <button type="button" @click="showVendorModal = false"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                        Batal
                    </button>
                    <button type="submit" class="rounded-lg bg-slate-800 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600">
                        Simpan Pemasok
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
