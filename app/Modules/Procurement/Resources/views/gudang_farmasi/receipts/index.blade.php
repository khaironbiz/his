@extends('layouts.app')

@section('title', 'Gudang Farmasi — Penerimaan Barang (GRN)')
@section('page_title', 'Gudang Farmasi — Penerimaan Barang / Goods Receipt (GRN)')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Penerimaan Barang">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Catat Penerimaan Barang (GRN)" subtitle="Otomatis menambah stok batch FEFO, memperbarui HPP rata-rata, dan menulis kartu stok">
        <form method="POST" action="{{ route('gudang_farmasi.procurement.receipts.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Gudang Tujuan</label>
                    <select name="warehouse_id" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                        @foreach ($warehouses as $wh)
                            <option value="{{ $wh->id }}" @selected($wh->id === $defaultWarehouse->id)>{{ $wh->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Pemasok / PBF</label>
                    <select name="vendor_id" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                        <option value="">-- Pilih Pemasok --</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}">{{ $vendor->code }} — {{ $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Referensi PO (Opsional)</label>
                    <select name="purchase_order_id"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                        <option value="">-- Tanpa PO --</option>
                        @foreach ($openOrders as $po)
                            <option value="{{ $po->id }}">{{ $po->po_number }} ({{ $po->vendor?->name }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Faktur / Surat Jalan</label>
                    <input type="text" name="vendor_invoice_number" placeholder="INV-PBF-2026-001"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-5">
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Item Perbekalan Farmasi</label>
                    <select name="items[0][inventory_item_id]" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                        <option value="">-- Pilih Perbekalan --</option>
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}">{{ $item->sku }} — {{ $item->name }} ({{ $item->supplyTypeLabel() }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Batch / Lot</label>
                    <input type="text" name="items[0][batch_number]" required placeholder="BATCH-2601"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tanggal ED</label>
                    <input type="date" name="items[0][expired_date]"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Qty</label>
                        <input type="number" step="0.01" min="0.01" name="items[0][qty_received]" required value="100"
                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Harga (Rp)</label>
                        <input type="number" step="0.01" min="0" name="items[0][unit_cost]" required value="1500"
                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                    Simpan Penerimaan (GRN)
                </button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Riwayat Penerimaan Barang (GRN)" subtitle="Daftar barang masuk Gudang Farmasi">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">No. GRN</th>
                        <th class="py-2 pr-3 font-medium">Pemasok & Faktur</th>
                        <th class="py-2 pr-3 font-medium">Gudang</th>
                        <th class="py-2 font-medium">Detail Item & Batch</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($receipts as $grn)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">
                                {{ $grn->grn_number }}
                                @if ($grn->purchaseOrder)
                                    <div class="text-[11px] font-normal text-sky-600 dark:text-sky-400">PO: {{ $grn->purchaseOrder->po_number }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                <div>{{ $grn->vendor?->name ?? '-' }}</div>
                                <div class="font-mono text-[11px] text-slate-500">{{ $grn->vendor_invoice_number ?: '-' }}</div>
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">{{ $grn->warehouse?->name ?? '-' }}</td>
                            <td class="py-2.5 text-slate-600 dark:text-slate-300">
                                @foreach ($grn->items as $line)
                                    <div>
                                        {{ $line->item?->name }} —
                                        <span class="font-mono tabular-nums">{{ number_format((float) $line->qty_received, 0, ',', '.') }}</span>
                                        (Batch {{ $line->batch_number }}{{ $line->expired_date ? ', ED '.$line->expired_date->format('d/m/Y') : '' }})
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-slate-500">Belum ada penerimaan barang.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
