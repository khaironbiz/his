@extends('layouts.app')

@section('title', 'Catatan Observasi Klinis')
@section('page_title', 'RME — Catatan Observasi & Tanda Vital (LOINC)')

@section('content')
<div class="w-full space-y-5">
    @php
        $activeAllergies = $encounter->patient->allergies->where('clinical_status', 'active');
    @endphp

    @if ($activeAllergies->isNotEmpty())
        <x-ui.alert-clinical level="critical" title="Peringatan Alergi Aktif — {{ $encounter->patient->full_name }} ({{ $encounter->patient->mrn }})">
            {{ $activeAllergies->map(fn ($a) => "{$a->substance_name} ({$a->criticality}: {$a->reaction})")->implode(' • ') }}
        </x-ui.alert-clinical>
    @endif

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        {{-- Form Input Observasi --}}
        <div class="lg:col-span-5">
            <x-ui.card title="Input Observasi Cepat" subtitle="No. Kunjungan: {{ $encounter->encounter_number }} • {{ $encounter->patient->full_name }}">
                <form method="POST" action="{{ route('perawat.clinical.observations.store', $encounter) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Parameter Klinis (LOINC)</label>
                        <select name="loinc_code" required class="mt-1 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            @foreach ($vitalsCatalog as $code => $meta)
                                <option value="{{ $code }}">{{ $meta['display'] }} ({{ $code }} • {{ $meta['unit'] }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nilai Numerik</label>
                            <input name="value_numeric" type="number" step="0.1" required placeholder="mis. 98" class="mt-1 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan Tambahan</label>
                            <input name="value_string" type="text" placeholder="opsional" class="mt-1 block min-h-[44px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        </div>
                    </div>

                    <x-ui.button type="submit" variant="primary" class="w-full">Simpan Observasi</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        {{-- Riwayat Observasi --}}
        <div class="lg:col-span-7">
            <x-ui.card title="Riwayat Observasi Kunjungan" subtitle="Diurutkan terbaru dengan penandaan otomatis nilai abnormal/kritis">
                <x-slot:actions>
                    <a
                        href="{{ route('dokter.clinical.encounters.show', $encounter) }}"
                        class="rounded-xl border border-sky-300 px-3 py-1.5 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                    >
                        Lihat / Buat CPPT (SOAP) →
                    </a>
                </x-slot:actions>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                        <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="py-2.5 pr-3">Waktu</th>
                                <th class="px-3 py-2.5">Parameter (LOINC)</th>
                                <th class="px-3 py-2.5 text-right">Nilai</th>
                                <th class="py-2.5 pl-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            @forelse ($encounter->observations as $obs)
                                <tr>
                                    <td class="py-2.5 pr-3 font-mono text-xs tabular-nums text-slate-500 dark:text-slate-400">
                                        {{ $obs->effective_at->format('d/m H:i') }}
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <p class="font-medium text-slate-900 dark:text-white">{{ $obs->display_name }}</p>
                                        <p class="font-mono text-[11px] text-slate-400">{{ $obs->loinc_code }}</p>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold tabular-nums text-slate-900 dark:text-white">
                                        {{ $obs->value_numeric !== null ? rtrim(rtrim(number_format($obs->value_numeric, 2, '.', ''), '0'), '.') : $obs->value_string }}
                                        <span class="text-xs font-normal text-slate-500">{{ $obs->unit }}</span>
                                    </td>
                                    <td class="py-2.5 pl-3">
                                        @php
                                            $variant = match ($obs->interpretation) {
                                                'critical' => 'critical',
                                                'high', 'low' => 'warning',
                                                default => 'verified',
                                            };
                                        @endphp
                                        <x-ui.badge :variant="$variant">{{ strtoupper($obs->interpretation) }}</x-ui.badge>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-6 text-center text-xs text-slate-500">Belum ada catatan observasi.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </div>
    </div>
</div>
@endsection
