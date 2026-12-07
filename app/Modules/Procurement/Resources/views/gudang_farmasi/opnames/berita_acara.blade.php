@extends('layouts.app')

@section('title', 'Berita Acara Stock Opname — '.$opname->ba_number)
@section('page_title', 'Berita Acara Stock Opname Gudang Farmasi')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 print:hidden dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('gudang_farmasi.procurement.opnames.index') }}"
           class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
            &larr; Kembali ke Daftar Opname
        </a>
        <div class="flex items-center gap-2">
            @if (! $opname->isFinalized())
                <form method="POST" action="{{ route('gudang_farmasi.procurement.opnames.finalize', $opname) }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                        Finalisasi & Sesuaikan Stok Sistem
                    </button>
                </form>
            @endif
            <button type="button" onclick="window.print()"
                    class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                Cetak Berita Acara
            </button>
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
        <div class="border-b border-slate-200 pb-4 text-center dark:border-slate-800">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                {{ \App\Shared\Support\TenantContext::tenant()?->name ?? 'Rumah Sakit' }} — Instalasi Farmasi
            </p>
            <h2 class="mt-1 text-lg font-bold uppercase tracking-wide text-slate-900 dark:text-white">
                {{ $opname->ba_title ?: 'Berita Acara Stock Opname Perbekalan Farmasi' }}
            </h2>
            <p class="mt-1 font-mono text-xs text-slate-600 dark:text-slate-300">
                Nomor: <span class="font-semibold">{{ $opname->ba_number }}</span> · Ref Opname: {{ $opname->opname_number }}
            </p>
            <div class="mt-2">
                <x-ui.badge :variant="$opname->isFinalized() ? 'verified' : 'warning'">
                    {{ $opname->isFinalized() ? 'FINALIZED (STOK DISESUAIKAN)' : 'DRAFT (BELUM DIFINALISASI)' }}
                </x-ui.badge>
            </div>
        </div>

        <div class="mt-4 space-y-2 text-xs leading-relaxed text-slate-700 dark:text-slate-300">
            <p>
                Pada hari ini tanggal <span class="font-mono font-semibold">{{ $opname->opname_date?->format('d F Y') }}</span>,
                telah dilaksanakan pemeriksaan fisik (<em>Stock Opname</em>) perbekalan farmasi (Obat, Alat Kesehatan Habis Pakai, dan BMHP)
                pada unit <span class="font-semibold text-slate-900 dark:text-white">{{ $opname->warehouse?->name }} ({{ $opname->warehouse?->code }})</span>
                dengan hasil sebagai berikut:
            </p>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <div class="text-[11px] text-slate-500">Total Batch Diperiksa</div>
                <div class="mt-1 font-mono text-base font-bold tabular-nums text-slate-900 dark:text-white">{{ $opname->items->count() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <div class="text-[11px] text-slate-500">Item Berselisih</div>
                <div class="mt-1 font-mono text-base font-bold tabular-nums {{ $totalDiscrepancyItems > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                    {{ $totalDiscrepancyItems }}
                </div>
            </div>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <div class="text-[11px] text-slate-500">Total Nilai Selisih</div>
                <div class="mt-1 font-mono text-base font-bold tabular-nums {{ $totalVarianceValue < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalVarianceValue, 2, ',', '.') }}
                </div>
            </div>
        </div>

        <div class="mt-5 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-y border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">
                        <th class="px-3 py-2 font-medium">No</th>
                        <th class="px-3 py-2 font-medium">Perbekalan Farmasi</th>
                        <th class="px-3 py-2 font-medium">Batch / ED</th>
                        <th class="px-3 py-2 text-right font-medium">Stok Sistem</th>
                        <th class="px-3 py-2 text-right font-medium">Stok Fisik</th>
                        <th class="px-3 py-2 text-right font-medium">Selisih</th>
                        <th class="px-3 py-2 text-right font-medium">Nilai Selisih</th>
                        <th class="px-3 py-2 font-medium">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($opname->items as $idx => $line)
                        <tr>
                            <td class="px-3 py-2 font-mono text-slate-500">{{ $idx + 1 }}</td>
                            <td class="px-3 py-2">
                                <div class="font-medium text-slate-900 dark:text-white">{{ $line->item?->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500">{{ $line->item?->sku }} · {{ $line->item?->supplyTypeLabel() }}</div>
                            </td>
                            <td class="px-3 py-2 font-mono text-slate-600 dark:text-slate-300">
                                {{ $line->batch_number ?: '-' }}
                                @if ($line->expired_date)
                                    <div class="text-[11px] text-slate-500">ED {{ $line->expired_date->format('d/m/Y') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                {{ number_format((float) $line->system_qty, 2, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-slate-900 dark:text-white">
                                {{ number_format((float) $line->physical_qty, 2, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono tabular-nums {{ $line->variance_qty < 0 ? 'font-semibold text-rose-600 dark:text-rose-400' : ($line->variance_qty > 0 ? 'font-semibold text-emerald-600 dark:text-emerald-400' : 'text-slate-500') }}">
                                {{ $line->variance_qty > 0 ? '+' : '' }}{{ number_format((float) $line->variance_qty, 2, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                Rp {{ number_format((float) $line->variance_value, 2, ',', '.') }}
                            </td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $line->notes ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($opname->adjustment_notes)
            <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 dark:border-slate-800 dark:bg-slate-800/40 dark:text-slate-300">
                <span class="font-semibold">Catatan Berita Acara:</span> {{ $opname->adjustment_notes }}
            </div>
        @endif

        <div class="mt-8 grid grid-cols-1 gap-6 text-center text-xs sm:grid-cols-4">
            <div>
                <p class="text-slate-500">Pelaksana Opname</p>
                <div class="mt-14 border-t border-slate-300 pt-2 font-semibold text-slate-900 dark:border-slate-700 dark:text-white">
                    {{ $opname->conductor?->name ?? 'Petugas Gudang Farmasi' }}
                </div>
            </div>
            <div>
                <p class="text-slate-500">Saksi 1 / Ketua Tim</p>
                <div class="mt-14 border-t border-slate-300 pt-2 font-semibold text-slate-900 dark:border-slate-700 dark:text-white">
                    {{ $opname->witness_1_name ?: '-' }}
                </div>
            </div>
            <div>
                <p class="text-slate-500">Saksi 2</p>
                <div class="mt-14 border-t border-slate-300 pt-2 font-semibold text-slate-900 dark:border-slate-700 dark:text-white">
                    {{ $opname->witness_2_name ?: '-' }}
                </div>
            </div>
            <div>
                <p class="text-slate-500">Mengetahui / Ka. Instalasi</p>
                <div class="mt-14 border-t border-slate-300 pt-2 font-semibold text-slate-900 dark:border-slate-700 dark:text-white">
                    {{ $opname->supervisor_name ?: '-' }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
