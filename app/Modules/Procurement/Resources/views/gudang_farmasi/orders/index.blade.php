@extends('layouts.app')

@section('title', 'Gudang Farmasi — Order Pembelian (PO)')
@section('page_title', 'Gudang Farmasi — Order Barang / Purchase Order (PO)')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Order Pembelian">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Buat Order Pembelian (PO)" subtitle="Pesan Obat, Alkes Habis Pakai, atau BMHP ke PBF/Pemasok">
        <form method="POST" action="{{ route('gudang_farmasi.procurement.orders.store') }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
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
            </div>

            <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800 sm:grid-cols-4">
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
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Qty Order</label>
                    <input type="number" step="0.01" min="0.01" name="items[0][qty]" required value="100"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Harga Satuan (Rp)</label>
                    <input type="number" step="0.01" min="0" name="items[0][unit_price]" required value="1500"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono tabular-nums text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    Terbitkan Purchase Order
                </button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Daftar Order Pembelian (PO)" subtitle="Riwayat pesanan ke PBF & distributor">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2 pr-3 font-medium">No. PO</th>
                        <th class="py-2 pr-3 font-medium">Pemasok</th>
                        <th class="py-2 pr-3 font-medium">Item</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 text-right font-medium">Total Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($orders as $po)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $po->po_number }}</td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">{{ $po->vendor?->name ?? '-' }}</td>
                            <td class="py-2.5 pr-3 text-slate-600 dark:text-slate-300">
                                @foreach ($po->items as $line)
                                    <div>{{ $line->item?->name }} — <span class="font-mono tabular-nums">{{ number_format((float) $line->qty, 0, ',', '.') }}</span></div>
                                @endforeach
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$po->status === 'received' ? 'verified' : 'warning'">{{ strtoupper($po->status) }}</x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right font-mono tabular-nums font-semibold text-slate-900 dark:text-white">
                                Rp {{ number_format((float) $po->total_amount, 2, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-slate-500">Belum ada order pembelian.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
