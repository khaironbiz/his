@extends('layouts.app')

@section('title', 'Unit Pengadaan — Antrean Usulan Pembelian (PR)')
@section('page_title', 'Unit Pengadaan — Review & Persetujuan Usulan Pembelian (PR)')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Persetujuan PR">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Daftar Usulan Pembelian (PR) dari Gudang" subtitle="Setujui PR agar siap dikonversi menjadi Order Pembelian (PO) / Surat Pesanan (SP) ke PBF distributor resmi.">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">No. PR & Gudang</th>
                        <th class="py-2.5 pr-3 font-medium">Prioritas</th>
                        <th class="py-2.5 pr-3 font-medium">Item & Manufacturer</th>
                        <th class="py-2.5 pr-3 font-medium">Status</th>
                        <th class="py-2.5 text-right font-medium">Aksi Pengadaan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($requisitions as $pr)
                        <tr>
                            <td class="py-2.5 pr-3">
                                <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $pr->pr_number }}</div>
                                <div class="text-[11px] text-slate-500">{{ $pr->warehouse?->name ?? 'Gudang Farmasi' }} · {{ $pr->created_at?->format('d/m/Y') }}</div>
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$pr->priority === 'cito' ? 'critical' : ($pr->priority === 'urgent' ? 'warning' : 'neutral')">
                                    {{ strtoupper((string) $pr->priority) }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                @foreach ($pr->items as $line)
                                    <div class="py-0.5">
                                        <span class="font-semibold">{{ $line->item?->name }}</span>
                                        — <span class="font-mono tabular-nums">{{ number_format((float) $line->qty_requested, 0, ',', '.') }}</span> {{ $line->uom }}
                                        @if ($line->item?->manufacturer)
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                Mfr: {{ $line->item->manufacturer->name }}
                                            </span>
                                        @endif
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="match ($pr->status) { 'approved', 'ordered' => 'verified', 'rejected' => 'critical', default => 'warning' }">
                                    {{ $pr->statusLabel() }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    @if (in_array($pr->status, ['draft', 'submitted'], true))
                                        <form method="POST" action="{{ route('pengadaan.procurement.requisitions.approve', $pr) }}">
                                            @csrf
                                            <button type="submit" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-emerald-700">
                                                Setujui PR
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('pengadaan.procurement.requisitions.reject', $pr) }}" class="inline-flex items-center gap-1">
                                            @csrf
                                            <input type="text" name="rejected_reason" required placeholder="Alasan tolak"
                                                   class="w-32 rounded-lg border border-slate-300 bg-white px-2 py-1 text-[11px] text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                            <button type="submit" class="rounded-lg border border-rose-300 px-2.5 py-1 text-[11px] font-semibold text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300">
                                                Tolak
                                            </button>
                                        </form>
                                    @endif

                                    @if (in_array($pr->status, ['approved', 'partially_ordered'], true) && auth()->user()?->hasRole('pengadaan'))
                                        <a href="{{ route('pengadaan.procurement.orders.index', ['pr_id' => $pr->id]) }}"
                                           class="rounded-lg bg-sky-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-sky-700">
                                            Konversi ke PO / SP →
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-slate-500">Belum ada Usulan Pembelian (PR) masuk.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
