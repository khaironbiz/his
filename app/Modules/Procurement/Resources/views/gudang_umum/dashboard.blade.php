@extends('layouts.app')

@section('title', 'Gudang Umum — Logistik Non-Medis')
@section('page_title', 'Gudang Umum — Workspace Logistik Non-Medis')

@section('content')
<div class="w-full space-y-5">
    <x-ui.card title="Workspace Gudang Umum" subtitle="Pengelolaan logistik non-medis, ATK, linen, dan perlengkapan operasional rumah sakit">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <div class="text-xs text-slate-500">Jumlah Gudang Umum Aktif</div>
                <div class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $warehouses->count() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <div class="text-xs text-slate-500">Total Item Logistik Umum</div>
                <div class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $itemCount }}</div>
            </div>
        </div>
    </x-ui.card>
</div>
@endsection
