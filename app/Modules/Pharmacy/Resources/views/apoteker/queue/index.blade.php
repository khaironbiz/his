@extends('layouts.app')

@section('title', 'Antrean Farmasi & Medication Safety')
@section('page_title', 'Farmasi — Telaah Resep, Klarifikasi & Dispensing')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Keselamatan Obat">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Antrean Resep Elektronik" subtitle="Obat High-Alert (merah) wajib verifikasi Double-Check petugas kedua sebelum dispensing">
        <div class="space-y-4">
            @forelse ($prescriptions as $rx)
                <div class="rounded-xl border border-slate-200/80 p-4 dark:border-slate-800">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-sm font-semibold text-slate-900 dark:text-white">{{ $rx->prescription_number }}</span>
                            <x-ui.badge :variant="$rx->status === 'dispensed' ? 'verified' : 'primary'">{{ strtoupper($rx->status) }}</x-ui.badge>
                        </div>
                        <span class="font-mono text-xs text-slate-500">{{ $rx->created_at->format('d M Y H:i') }}</span>
                    </div>

                    <div class="mt-3 space-y-2">
                        @foreach ($rx->items as $item)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-slate-800/60">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-slate-900 dark:text-white">
                                        {{ $item->is_compound ? ($item->compound_name ?: 'Racikan') : ($item->medication?->name ?? 'Obat') }}
                                    </span>
                                    <span class="font-mono tabular-nums text-slate-500">Qty: {{ $item->qty }}</span>
                                    @if ($item->is_high_alert)
                                        <x-ui.badge variant="critical">HIGH-ALERT</x-ui.badge>
                                    @endif
                                    @if ($item->medication?->is_lasa)
                                        <x-ui.badge variant="warning">LASA</x-ui.badge>
                                    @endif
                                    @if ($item->isStopped())
                                        <x-ui.badge variant="critical">STOPPED</x-ui.badge>
                                    @endif
                                </div>
                                <span class="text-slate-500">{{ $item->frequency ?: '-' }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="py-6 text-center text-xs text-slate-500">Belum ada resep masuk pada antrean farmasi.</p>
            @endforelse
        </div>
    </x-ui.card>
</div>
@endsection
