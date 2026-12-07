@extends('layouts.app')

@section('title', 'Gudang Gizi — Logistik Bahan Makanan')
@section('page_title', 'Gudang Gizi — Workspace Logistik Instalasi Gizi')

@section('content')
<div class="w-full space-y-5">
    <x-ui.card title="Workspace Gudang Gizi" subtitle="Pengelolaan bahan makanan basah, kering, susu formula, dan nutrisi klinis">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <div class="text-xs text-slate-500">Jumlah Gudang Gizi Aktif</div>
                <div class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $warehouses->count() }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                <div class="text-xs text-slate-500">Total Item Bahan Gizi</div>
                <div class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $itemCount }}</div>
            </div>
        </div>
    </x-ui.card>
</div>
@endsection
