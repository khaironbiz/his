@extends('layouts.app')

@section('title', 'Unit Pengadaan — Order Pembelian (PO / SP)')
@section('page_title', 'Unit Pengadaan — Order Pembelian (PO) & Surat Pesanan (SP)')

@section('content')
@php
    $initialRows = [];
    if ($selectedPr !== null) {
        foreach ($selectedPr->items as $prLine) {
            $invItem = $prLine->item;
            $label = $invItem
                ? $invItem->sku.' — '.$invItem->name.($invItem->manufacturer ? ' ['.$invItem->manufacturer->name.']' : '')
                : '';

            $initialRows[] = [
                'inventory_item_id' => (string) $prLine->inventory_item_id,
                'query' => $label,
                'selected_label' => $label,
                'manufacturer_id' => $invItem?->manufacturer_id ? (string) $invItem->manufacturer_id : null,
                'manufacturer_name' => $invItem?->manufacturer?->name,
                'base_uom' => $invItem?->base_uom ?? '',
                'results' => [],
                'open' => false,
                'loading' => false,
                'qty' => (float) ($prLine->qty_approved ?? $prLine->qty_requested),
                'unit_price' => (float) ($invItem?->avg_cost ?? 0),
                'discount' => 0,
                'tax_ppn' => 0,
            ];
        }
    }
    if ($initialRows === []) {
        $initialRows[] = [
            'inventory_item_id' => '',
            'query' => '',
            'selected_label' => '',
            'manufacturer_id' => null,
            'manufacturer_name' => null,
            'base_uom' => '',
            'results' => [],
            'open' => false,
            'loading' => false,
            'qty' => 100,
            'unit_price' => 0,
            'discount' => 0,
            'tax_ppn' => 0,
        ];
    }
@endphp

<div
    x-data="{
        selectedVendorId: @js((string) old('vendor_id', '')),
        vendorMfrMap: @js($vendorManufacturerMap),
        searchUrl: @js($itemSearchUrl),
        rows: @js($initialRows),
        timers: {},
        addRow() {
            this.rows.push({
                inventory_item_id: '',
                query: '',
                selected_label: '',
                manufacturer_id: null,
                manufacturer_name: null,
                base_uom: '',
                results: [],
                open: false,
                loading: false,
                qty: 100,
                unit_price: 0,
                discount: 0,
                tax_ppn: 0
            });
        },
        removeRow(idx) {
            if (this.rows.length > 1) this.rows.splice(idx, 1);
        },
        isRowAllowed(row) {
            if (!this.selectedVendorId || !row.inventory_item_id) return true;
            if (!row.manufacturer_id) return true;
            const allowedMfrs = this.vendorMfrMap[this.selectedVendorId] || [];
            return allowedMfrs.includes(row.manufacturer_id);
        },
        onSearchInput(idx) {
            const row = this.rows[idx];
            if (row.selected_label && row.query !== row.selected_label) {
                row.inventory_item_id = '';
                row.selected_label = '';
                row.manufacturer_id = null;
                row.manufacturer_name = null;
                row.base_uom = '';
            }
            const q = (row.query || '').trim();
            if (this.timers[idx]) clearTimeout(this.timers[idx]);
            if (q.length < 3) {
                row.results = [];
                row.loading = false;
                row.open = q.length > 0;
                return;
            }
            row.loading = true;
            row.open = true;
            this.timers[idx] = setTimeout(async () => {
                try {
                    const params = new URLSearchParams({ q });
                    if (this.selectedVendorId) params.set('vendor_id', this.selectedVendorId);
                    const res = await fetch(`${this.searchUrl}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) throw new Error('Search failed');
                    const json = await res.json();
                    row.results = Array.isArray(json.data) ? json.data : [];
                } catch (e) {
                    row.results = [];
                } finally {
                    row.loading = false;
                }
            }, 250);
        },
        selectItem(idx, item) {
            const row = this.rows[idx];
            const label = `${item.sku} — ${item.name}${item.manufacturer_name ? ' [' + item.manufacturer_name + ']' : ''}`;
            row.inventory_item_id = item.id;
            row.query = label;
            row.selected_label = label;
            row.manufacturer_id = item.manufacturer_id;
            row.manufacturer_name = item.manufacturer_name;
            row.base_uom = item.base_uom || '';
            if (!row.unit_price || Number(row.unit_price) === 0) {
                row.unit_price = item.avg_cost || 0;
            }
            row.results = [];
            row.open = false;
        },
        clearItem(idx) {
            const row = this.rows[idx];
            row.inventory_item_id = '';
            row.query = '';
            row.selected_label = '';
            row.manufacturer_id = null;
            row.manufacturer_name = null;
            row.base_uom = '';
            row.results = [];
            row.open = false;
        }
    }"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Order Pembelian (Hard Block Distributor-Manufacturer)">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Terbitkan Order Pembelian (PO) / Surat Pesanan (SP)" subtitle="Eksklusif Unit Pengadaan — item yang memiliki Manufacturer hanya dapat dipesan ke PBF distributor resminya (Hard Block).">
        <form method="POST" action="{{ route('pengadaan.procurement.orders.store') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Pemasok / PBF *</label>
                    <select name="vendor_id" x-model="selectedVendorId" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="">-- Pilih Pemasok (PBF) --</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @disabled(! $vendor->isEligibleForOrder())>
                                {{ $vendor->code }} — {{ $vendor->name }}
                                ({{ $vendor->vendorManufacturers->where('is_active', true)->count() }} Mfr)
                                @if (! $vendor->isEligibleForOrder())
                                    [IZIN EXPIRED]
                                @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis Surat Pesanan (SP)</label>
                    <select name="order_type" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @foreach ($orderTypes as $ot)
                            <option value="{{ $ot->value }}">{{ $ot->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Referensi PR (Opsional)</label>
                    <select name="purchase_requisition_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="">-- PO Langsung --</option>
                        @foreach ($approvedPrs as $pr)
                            <option value="{{ $pr->id }}" @selected($selectedPr?->id === $pr->id)>
                                {{ $pr->pr_number }} ({{ $pr->items->count() }} item)
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Gudang Tujuan</label>
                    <select name="warehouse_id" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="">-- Gudang Farmasi Pusat --</option>
                        @foreach ($warehouses as $wh)
                            <option value="{{ $wh->id }}" @selected($selectedPr?->warehouse_id === $wh->id)>{{ $wh->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tanggal PO</label>
                    <input type="date" name="order_date" value="{{ now()->toDateString() }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Estimasi Kirim</label>
                    <input type="date" name="expected_delivery_date" value="{{ now()->addDays(3)->toDateString() }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan PO / SP</label>
                    <input type="text" name="notes" placeholder="Catatan pengiriman / cold chain"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">Item Perbekalan Farmasi</span>
                    <button type="button" @click="addRow()" class="rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-50 dark:border-sky-500/40 dark:text-sky-300">
                        + Tambah Item
                    </button>
                </div>

                <template x-for="(row, idx) in rows" :key="idx">
                    <div class="grid grid-cols-1 gap-2.5 rounded-xl border p-3 sm:grid-cols-12"
                         :class="isRowAllowed(row) ? 'border-slate-200 dark:border-slate-800' : 'border-rose-400 bg-rose-50/50 dark:border-rose-500/60 dark:bg-rose-500/10'">
                        <div class="relative sm:col-span-5" @click.outside="row.open = false">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">
                                Cari Item Perbekalan <span class="text-slate-400">(min. 3 karakter: SKU / Nama / KFA)</span>
                            </label>
                            <input type="hidden" :name="'items[' + idx + '][inventory_item_id]'" x-model="row.inventory_item_id" required>

                            <div class="relative">
                                <input
                                    type="text"
                                    x-model="row.query"
                                    @input="onSearchInput(idx)"
                                    @focus="if ((row.query || '').trim().length >= 3 && row.results.length > 0) row.open = true"
                                    autocomplete="off"
                                    placeholder="Ketik min. 3 karakter (mis. Paracetamol / OBT-)..."
                                    class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-3 pr-8 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                                >
                                <button
                                    type="button"
                                    x-show="row.query"
                                    @click="clearItem(idx)"
                                    title="Hapus pilihan"
                                    class="absolute inset-y-0 right-2 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                                >✕</button>
                            </div>

                            {{-- Dropdown hasil pencarian async --}}
                            <div
                                x-show="row.open"
                                x-cloak
                                class="absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900"
                            >
                                <template x-if="(row.query || '').trim().length < 3">
                                    <div class="px-3 py-2 text-[11px] text-slate-500 dark:text-slate-400">
                                        Ketik minimal 3 karakter untuk mencari item perbekalan...
                                    </div>
                                </template>

                                <template x-if="row.loading">
                                    <div class="px-3 py-2 text-[11px] text-sky-600 dark:text-sky-400">
                                        Mencari perbekalan farmasi...
                                    </div>
                                </template>

                                <template x-if="!row.loading && (row.query || '').trim().length >= 3 && row.results.length === 0">
                                    <div class="px-3 py-2 text-[11px] text-slate-500 dark:text-slate-400">
                                        Tidak ada item perbekalan yang cocok.
                                    </div>
                                </template>

                                <template x-for="item in row.results" :key="item.id">
                                    <button
                                        type="button"
                                        @click="selectItem(idx, item)"
                                        class="flex w-full items-start justify-between gap-2 border-b border-slate-100 px-3 py-2 text-left text-xs last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/70"
                                    >
                                        <div>
                                            <div class="font-semibold text-slate-900 dark:text-white">
                                                <span class="font-mono text-[11px] text-sky-700 dark:text-sky-400" x-text="item.sku"></span>
                                                — <span x-text="item.name"></span>
                                            </div>
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                                <span x-text="item.supply_type_label"></span> · Satuan: <span class="font-mono" x-text="item.base_uom"></span>
                                                <template x-if="item.manufacturer_name">
                                                    <span> · Mfr: <strong x-text="item.manufacturer_name"></strong></span>
                                                </template>
                                            </div>
                                        </div>
                                        <div class="shrink-0">
                                            <template x-if="selectedVendorId && item.manufacturer_id">
                                                <span
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                                                    :class="item.is_distributor_valid
                                                        ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'
                                                        : 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300'"
                                                    x-text="item.is_distributor_valid ? 'Distributor Resmi' : 'Bukan Distributor'"
                                                ></span>
                                            </template>
                                        </div>
                                    </button>
                                </template>
                            </div>

                            <template x-if="selectedVendorId && row.inventory_item_id && !isRowAllowed(row)">
                                <p class="mt-1 text-[11px] font-semibold text-rose-700 dark:text-rose-300">
                                    DIBLOKIR: PBF terpilih bukan distributor resmi untuk <span x-text="row.manufacturer_name"></span>.
                                </p>
                            </template>
                            <template x-if="row.inventory_item_id && isRowAllowed(row) && row.manufacturer_name">
                                <p class="mt-1 text-[11px] text-emerald-700 dark:text-emerald-400">
                                    Manufacturer: <span x-text="row.manufacturer_name"></span>
                                    <span x-show="row.base_uom"> · Satuan: <span class="font-mono" x-text="row.base_uom"></span></span>
                                </p>
                            </template>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Qty</label>
                            <input type="number" step="0.01" min="0.01" :name="'items[' + idx + '][qty]'" x-model="row.qty" required
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Harga Satuan (Rp)</label>
                            <input type="number" step="0.01" min="0" :name="'items[' + idx + '][unit_price]'" x-model="row.unit_price" required
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Diskon (Rp)</label>
                            <input type="number" step="0.01" min="0" :name="'items[' + idx + '][discount]'" x-model="row.discount"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div class="flex items-end justify-end sm:col-span-1">
                            <button type="button" @click="removeRow(idx)" x-show="rows.length > 1"
                                    class="rounded-lg border border-rose-300 px-2.5 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300">
                                ✕
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    Terbitkan PO / Surat Pesanan
                </button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Daftar Order Pembelian (PO / SP)" subtitle="Riwayat pesanan resmi ke PBF & status penerimaan di Gudang Farmasi">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">No. PO / SP</th>
                        <th class="py-2 pr-3 font-medium">Pemasok (PBF)</th>
                        <th class="py-2 pr-3 font-medium">Item & Progres Terima</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 pr-3 text-right font-medium">Total Nilai</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($orders as $po)
                        <tr>
                            <td class="py-2.5 pr-3">
                                <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $po->po_number }}</div>
                                <div class="text-[11px] text-slate-500">{{ $po->orderTypeLabel() }} @if ($po->purchaseRequisition) · {{ $po->purchaseRequisition->pr_number }} @endif</div>
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                <div class="font-medium">{{ $po->vendor?->name ?? '-' }}</div>
                                <div class="font-mono text-[11px] text-slate-400">TOP {{ (int) ($po->payment_term_days ?? 30) }} hr</div>
                            </td>
                            <td class="py-2.5 pr-3 text-slate-600 dark:text-slate-300">
                                @foreach ($po->items as $line)
                                    <div>
                                        {{ $line->item?->name }} —
                                        <span class="font-mono tabular-nums">{{ number_format((float) $line->qty_received, 0, ',', '.') }}/{{ number_format((float) $line->qty, 0, ',', '.') }}</span>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="match ($po->status) { 'received' => 'verified', 'cancelled' => 'critical', default => 'warning' }">
                                    {{ $po->statusLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 pr-3 text-right font-mono tabular-nums font-semibold text-slate-900 dark:text-white">
                                Rp {{ number_format((float) $po->total_amount, 0, ',', '.') }}
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('pengadaan.procurement.orders.print', $po) }}" target="_blank"
                                       class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                        Cetak SP
                                    </a>
                                    @if (in_array($po->status, ['draft', 'ordered'], true))
                                        <form method="POST" action="{{ route('pengadaan.procurement.orders.cancel', $po) }}">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-rose-300 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300">
                                                Batal
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-slate-500">Belum ada Order Pembelian (PO/SP).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
