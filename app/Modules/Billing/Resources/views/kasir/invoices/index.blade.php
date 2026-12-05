@extends('layouts.app')

@section('title', 'Kasir & Faktur Tagihan')
@section('page_title', 'Billing — Faktur Pasien & Pembayaran Kasir')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Daftar Faktur Tagihan" subtitle="Terintegrasi otomatis dengan auto-billing dari Farmasi & Tindakan Klinis">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">No. Faktur</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Terbayar</th>
                        <th class="py-3 pl-4">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs font-semibold text-slate-900 dark:text-white">{{ $invoice->invoice_number }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($invoice->total, 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($invoice->paid_amount, 2, ',', '.') }}</td>
                            <td class="py-3 pl-4">
                                <x-ui.badge :variant="$invoice->status === 'paid' ? 'verified' : ($invoice->status === 'partial' ? 'warning' : 'critical')">
                                    {{ strtoupper($invoice->status) }}
                                </x-ui.badge>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-xs text-slate-500">Belum ada faktur tagihan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
