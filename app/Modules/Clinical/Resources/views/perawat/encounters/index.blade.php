@extends('layouts.app')

@section('title', 'Daftar Kunjungan Aktif (Perawat)')
@section('page_title', 'Perawat — Antrean Pengkajian Awal, Triase IGD &amp; Observasi LOINC')

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Antrean Keperawatan" subtitle="Rawat Jalan: Periksa Awal (TTV) lalu Arahkan ke Dokter • IGD: Lakukan Triase IGD">
        <x-slot:actions>
            <form method="GET" action="{{ route('perawat.clinical.encounters.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="class" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Kelas</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->value }}" @selected($classFilter === $cls->value)>{{ $cls->shortLabel() }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari MRN / Nama / No. Kunjungan..." class="h-10 w-52 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <x-ui.button type="submit" variant="secondary" class="min-h-[40px] px-3 text-xs">Filter</x-ui.button>
            </form>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">No. Kunjungan / Antrean</th>
                        <th class="px-4 py-3">Pasien</th>
                        <th class="px-4 py-3">Kelas &amp; Lokasi</th>
                        <th class="px-4 py-3">Tahap Klinis</th>
                        <th class="py-3 pl-4 text-right">Aksi Keperawatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($encounters as $encounter)
                        @php($stage = $encounter->care_stage?->value)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-mono text-xs font-semibold tabular-nums text-sky-600 dark:text-cyan-400">{{ $encounter->encounter_number }}</p>
                                @if ($encounter->queue_number)
                                    <p class="font-mono text-[11px] tabular-nums text-slate-500">{{ $encounter->queue_number }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $encounter->patient?->full_name }}</p>
                                <p class="font-mono text-xs tabular-nums text-slate-500">{{ $encounter->patient?->mrn }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <span class="font-semibold">{{ $encounter->class->shortLabel() }}</span>
                                <p class="text-slate-500">{{ $encounter->location?->name ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                @if ($encounter->care_stage)
                                    <x-ui.badge :variant="$encounter->care_stage->badgeVariant()">{{ $encounter->care_stage->label() }}</x-ui.badge>
                                @else
                                    <x-ui.badge :variant="$encounter->status->badgeVariant()">{{ $encounter->status->value }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="flex justify-end gap-2">
                                    @if ($stage === 'waiting_nurse')
                                        <form method="POST" action="{{ route('perawat.clinical.encounters.update-stage', $encounter) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="care_stage" value="nurse_assessment">
                                            <x-ui.button type="submit" variant="primary" class="min-h-[34px] px-3 text-xs">Mulai Periksa Perawat</x-ui.button>
                                        </form>
                                    @elseif ($stage === 'nurse_assessment')
                                        <form method="POST" action="{{ route('perawat.clinical.encounters.update-stage', $encounter) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="care_stage" value="waiting_doctor">
                                            <x-ui.button type="submit" variant="primary" class="min-h-[34px] px-3 text-xs">Arahkan ke Dokter</x-ui.button>
                                        </form>
                                    @elseif ($stage === 'waiting_triage')
                                        <form method="POST" action="{{ route('perawat.clinical.encounters.update-stage', $encounter) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="care_stage" value="triage">
                                            <x-ui.button type="submit" variant="primary" class="min-h-[34px] px-3 text-xs">Mulai Triase IGD</x-ui.button>
                                        </form>
                                    @endif
                                    <a href="{{ route('perawat.clinical.observations.index', $encounter) }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                        Observasi TTV
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-xs text-slate-500">Tidak ada kunjungan aktif saat ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
@endsection
