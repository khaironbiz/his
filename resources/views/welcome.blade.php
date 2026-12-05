@extends('layouts.app')

@section('title', 'Fondasi Sistem')
@section('page_title', 'HIS + RME + ERP — Fondasi Sprint 1')

@section('content')
<div class="w-full space-y-6">
    {{-- Hero Status Banner --}}
    <div class="relative overflow-hidden rounded-2xl border border-slate-200/80 bg-gradient-to-br from-white via-sky-50/40 to-cyan-50/60 p-6 dark:border-slate-800 dark:from-slate-900 dark:via-slate-900 dark:to-cyan-950/30">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="max-w-2xl space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge variant="verified">Sprint 1 Active</x-ui.badge>
                    <x-ui.badge variant="primary">Multi-Tenant RLS</x-ui.badge>
                    <x-ui.badge variant="neutral">Blade + Tailwind + Alpine</x-ui.badge>
                </div>
                <h2 class="text-xl font-bold tracking-tight text-slate-900 dark:text-white sm:text-2xl">
                    {{ $tenant?->name ?? 'RS Umum Nusantara' }}
                </h2>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    Platform Modular Monolith 7 PostgreSQL Schemas (103 tabel) siap dikembangkan bertahap untuk RME, Farmasi FEFO, Billing, dan Akuntansi ERP.
                </p>
            </div>
            <div class="rounded-xl border border-slate-200/80 bg-white/80 px-4 py-3 font-mono text-xs dark:border-slate-800 dark:bg-slate-950/60">
                <p class="text-slate-500 dark:text-slate-400">Tenant Code</p>
                <p class="mt-0.5 text-sm font-semibold tabular-nums text-sky-600 dark:text-cyan-400">{{ $tenant?->code ?? '-' }}</p>
            </div>
        </div>
    </div>

    {{-- Key Architecture Metrics --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.card>
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">PostgreSQL Schemas</p>
            <p class="mt-2 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">7</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">master, clinical, pharmacy, billing, accounting, procurement, audit</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Modul Domain Terisolasi</p>
            <p class="mt-2 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">11</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tanpa mutasi model lintas modul</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Target Skema Tabel</p>
            <p class="mt-2 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">103</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">4 global + 99 tenant-scoped RLS</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Standar Autentikasi</p>
            <p class="mt-2 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">3-Factor</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Username + PIN + Google Auth TOTP</p>
        </x-ui.card>
    </div>

    {{-- Clinical Safety Component Preview --}}
    <x-ui.card title="Pratinjau Standar Keselamatan Klinis" subtitle="Komponen Blade reusable untuk banner alergi & peringatan obat high-alert">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <x-ui.alert-clinical level="critical" title="Contoh Banner Alergi / High-Alert">
                Penisilin (Criticality: High — Anafilaksis). Peringatan ini akan selalu tersemat di atas form CPPT & peresepan dokter.
            </x-ui.alert-clinical>
            <x-ui.alert-clinical level="warning" title="Contoh Peringatan LASA / Double-Check">
                Obat High-Alert wajib verifikasi 2 petugas (Apoteker/Perawat) + re-verifikasi PIN sebelum dispensing.
            </x-ui.alert-clinical>
        </div>
    </x-ui.card>
</div>
@endsection
