@extends('layouts.app')

@section('title', 'Laporan Keuangan ERP')
@section('page_title', 'Akuntansi — Neraca Saldo & Laba-Rugi per Cost Center')

@section('content')
<div class="w-full space-y-5">
    <x-ui.card title="Neraca Saldo (Trial Balance)" subtitle="Periode {{ $startDate }} s/d {{ $endDate }} • Terisolasi otomatis per RS">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2.5 pr-4">Kode</th>
                        <th class="px-4 py-2.5">Nama Akun</th>
                        <th class="px-4 py-2.5">Tipe</th>
                        <th class="px-4 py-2.5 text-right">Debit</th>
                        <th class="px-4 py-2.5 text-right">Kredit</th>
                        <th class="py-2.5 pl-4 text-right">Saldo Bersih</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($trialBalance as $row)
                        <tr>
                            <td class="py-2.5 pr-4 font-mono text-xs font-semibold">{{ $row->account_code }}</td>
                            <td class="px-4 py-2.5">{{ $row->account_name }}</td>
                            <td class="px-4 py-2.5"><x-ui.badge variant="neutral">{{ $row->account_type }}</x-ui.badge></td>
                            <td class="px-4 py-2.5 text-right font-mono tabular-nums">{{ number_format((float) $row->total_debit, 2, ',', '.') }}</td>
                            <td class="px-4 py-2.5 text-right font-mono tabular-nums">{{ number_format((float) $row->total_credit, 2, ',', '.') }}</td>
                            <td class="py-2.5 pl-4 text-right font-mono font-semibold tabular-nums">{{ number_format((float) $row->net_balance, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-xs text-slate-500">Belum ada akun COA.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.card title="Laba-Rugi per Cost Center (Profit &amp; Loss)" subtitle="Pendapatan, HPP (COGS), &amp; Beban Operasional">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2.5 pr-4">Unit / Cost Center</th>
                        <th class="px-4 py-2.5">Akun</th>
                        <th class="px-4 py-2.5">Tipe</th>
                        <th class="py-2.5 pl-4 text-right">Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($profitAndLoss as $row)
                        <tr>
                            <td class="py-2.5 pr-4 font-medium">{{ $row->cost_center_name ?? 'Umum' }}</td>
                            <td class="px-4 py-2.5 font-mono text-xs">{{ $row->account_code }} — {{ $row->account_name }}</td>
                            <td class="px-4 py-2.5"><x-ui.badge :variant="$row->account_type === 'REVENUE' ? 'verified' : 'warning'">{{ $row->account_type }}</x-ui.badge></td>
                            <td class="py-2.5 pl-4 text-right font-mono font-semibold tabular-nums">{{ number_format((float) $row->amount, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-xs text-slate-500">Belum ada transaksi laba-rugi pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
