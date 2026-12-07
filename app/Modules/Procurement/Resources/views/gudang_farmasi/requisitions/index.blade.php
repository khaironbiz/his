@extends('layouts.app')

@section('title', 'Gudang Farmasi — Usulan Pembelian (PR)')
@section('page_title', 'Gudang Farmasi — Usulan Pembelian / Purchase Requisition (PR)')

@section('content')
<div
    x-data="{
        rows: [{ inventory_item_id: '', qty_requested: 100, notes: '' }],
        addRow() { this.rows.push({ inventory_item_id: '', qty_requested: 100, notes: '' }); },
        removeRow(idx) { if (this.rows.length > 1) this.rows.splice(idx, 1); },
        fillSuggestions(suggestions) {
            if (!suggestions.length) return;
            this.rows = suggestions.map(s => ({
                inventory_item_id: s.inventory_item_id,
                qty_requested: s.suggested_qty,
                notes: 'Auto-reorder (stok: ' + s.current_stock + ')'
            }));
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
        <x-ui.alert-clinical level="critical" title="Validasi Usulan Pembelian (PR)">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    @if (count($lowStockSuggestions) > 0)
        @php
            $suggestionPayload = array_map(static fn (array $s): array => [
                'inventory_item_id' => (string) $s['item']->id,
                'suggested_qty' => $s['suggested_qty'],
                'current_stock' => $s['current_stock'],
            ], $lowStockSuggestions);
        @endphp
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <div>
                <span class="font-semibold">{{ count($lowStockSuggestions) }} item perbekalan farmasi</span> berada di bawah atau sama dengan Reorder Point / Min Stock pada {{ $warehouse->name }}.
            </div>
            <button type="button"
                    @click="fillSuggestions(@js($suggestionPayload))"
                    class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-amber-700">
                Isi Otomatis Item Stok Kritis
            </button>
        </div>
    @endif

    <x-ui.card title="Buat Usulan Pembelian (PR)" subtitle="Usulan dari Gudang Farmasi akan ditinjau & dikonversi menjadi PO/SP secara eksklusif oleh Unit Pengadaan.">
        <form method="POST" action="{{ route('gudang_farmasi.procurement.requisitions.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Prioritas</label>
                    <select name="priority" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="normal">Normal</option>
                        <option value="urgent">Urgent</option>
                        <option value="cito">CITO (Darurat)</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tanggal Dibutuhkan</label>
                    <input type="date" name="needed_by_date" value="{{ now()->addDays(7)->toDateString() }}"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan Usulan</label>
                    <input type="text" name="notes" placeholder="Kebutuhan rutin / stok menipis"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">Daftar Item yang Diusulkan</span>
                    <button type="button" @click="addRow()" class="rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-50 dark:border-sky-500/40 dark:text-sky-300">
                        + Tambah Baris
                    </button>
                </div>

                <template x-for="(row, idx) in rows" :key="idx">
                    <div class="grid grid-cols-1 gap-2.5 rounded-xl border border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-12">
                        <div class="sm:col-span-6">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Item Perbekalan Farmasi</label>
                            <select :name="'items[' + idx + '][inventory_item_id]'" x-model="row.inventory_item_id" required
                                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="">-- Pilih Item --</option>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}">
                                        {{ $item->sku }} — {{ $item->name }}
                                        @if ($item->manufacturer)
                                            [Mfr: {{ $item->manufacturer->name }}]
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Qty Usulan</label>
                            <input type="number" step="0.01" min="0.01" :name="'items[' + idx + '][qty_requested]'" x-model="row.qty_requested" required
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        </div>
                        <div class="sm:col-span-3">
                            <label class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Keterangan</label>
                            <input type="text" :name="'items[' + idx + '][notes]'" x-model="row.notes" placeholder="Catatan item"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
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
                    Ajukan Usulan Pembelian (PR)
                </button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Riwayat Usulan Pembelian (PR)" subtitle="Pantau status persetujuan Unit Pengadaan dan nomor PO/SP yang diterbitkan">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">No. PR</th>
                        <th class="py-2 pr-3 font-medium">Prioritas</th>
                        <th class="py-2 pr-3 font-medium">Item Diusulkan</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 font-medium">PO / SP Terkait</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($requisitions as $pr)
                        <tr>
                            <td class="py-2.5 pr-3">
                                <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $pr->pr_number }}</div>
                                <div class="text-[11px] text-slate-400">{{ $pr->created_at?->format('d/m/Y H:i') }}</div>
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$pr->priority === 'cito' ? 'critical' : ($pr->priority === 'urgent' ? 'warning' : 'neutral')">
                                    {{ strtoupper((string) $pr->priority) }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                @foreach ($pr->items as $line)
                                    <div>
                                        {{ $line->item?->name }} —
                                        <span class="font-mono tabular-nums font-semibold">{{ number_format((float) $line->qty_requested, 0, ',', '.') }}</span> {{ $line->uom }}
                                        @if ($line->preferredVendor)
                                            <span class="text-[11px] text-sky-600 dark:text-sky-400">(Saran PBF: {{ $line->preferredVendor->name }})</span>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="match ($pr->status) { 'approved', 'ordered' => 'verified', 'rejected' => 'critical', default => 'warning' }">
                                    {{ $pr->statusLabel() }}
                                </x-ui.badge>
                                @if ($pr->rejected_reason)
                                    <div class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">Alasan: {{ $pr->rejected_reason }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                @forelse ($pr->purchaseOrders as $po)
                                    <div>{{ $po->po_number }} ({{ strtoupper($po->status) }})</div>
                                @empty
                                    <span class="text-slate-400">-</span>
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-slate-500">Belum ada Usulan Pembelian (PR).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
