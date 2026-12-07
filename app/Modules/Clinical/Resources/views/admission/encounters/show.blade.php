@extends('layouts.app')

@section('title', 'Detail Kunjungan '.$encounter->encounter_number)
@section('page_title', 'Detail Kunjungan — '.$encounter->encounter_number)

@section('content')
<div class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admission.clinical.encounters.index') }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-cyan-400">
            &larr; Kembali ke Daftar Kunjungan
        </a>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge :variant="$encounter->status->badgeVariant()">FHIR: {{ $encounter->status->value }}</x-ui.badge>
            @if ($encounter->care_stage)
                <x-ui.badge :variant="$encounter->care_stage->badgeVariant()">{{ $encounter->care_stage->label() }}</x-ui.badge>
            @endif
            <a href="{{ route('clinical.encounters.fhir', $encounter) }}" target="_blank" class="rounded-xl border border-sky-300 px-3 py-1.5 font-mono text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10">
                Buka application/fhir+json
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        {{-- Ringkasan Pasien & Kunjungan --}}
        <x-ui.card title="Informasi Kunjungan" subtitle="Identitas pasien, kelas layanan, lokasi aktif, & DPJP" class="lg:col-span-2">
            <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-500 dark:text-slate-400">Pasien</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900 dark:text-white">{{ $encounter->patient?->full_name }}</dd>
                    <dd class="font-mono text-xs tabular-nums text-sky-600 dark:text-cyan-400">{{ $encounter->patient?->mrn }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500 dark:text-slate-400">Kelas &amp; Antrean</dt>
                    <dd class="mt-0.5 font-semibold text-slate-900 dark:text-white">{{ $encounter->class->label() }} ({{ $encounter->class->fhirCode() }})</dd>
                    <dd class="font-mono text-xs tabular-nums text-slate-500">{{ $encounter->queue_number ?: 'Tanpa Antrean' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500 dark:text-slate-400">Lokasi / Bed Aktif</dt>
                    <dd class="mt-0.5 font-medium text-slate-900 dark:text-white">
                        {{ $encounter->location?->parent?->name ? $encounter->location->parent->name.' → ' : '' }}{{ $encounter->location?->name ?? '-' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500 dark:text-slate-400">DPJP</dt>
                    <dd class="mt-0.5 font-medium text-slate-900 dark:text-white">{{ $encounter->dpjp?->full_name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500 dark:text-slate-400">Penjamin &amp; SEP</dt>
                    <dd class="mt-0.5 text-slate-900 dark:text-white">{{ $encounter->payer?->name ?? 'Umum / Pribadi' }} {{ $encounter->sep_number ? '• SEP: '.$encounter->sep_number : '' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500 dark:text-slate-400">Waktu Admisi / Pulang</dt>
                    <dd class="mt-0.5 font-mono text-xs tabular-nums text-slate-700 dark:text-slate-300">
                        Masuk: {{ $encounter->admitted_at?->format('d/m/Y H:i') }}
                        @if ($encounter->discharged_at)
                            <br>Pulang: {{ $encounter->discharged_at->format('d/m/Y H:i') }} ({{ $encounter->discharge_disposition }})
                        @endif
                    </dd>
                </div>
            </dl>
            @if ($encounter->reason_text)
                <div class="mt-4 rounded-xl bg-slate-50 p-3 text-xs text-slate-700 dark:bg-slate-800/60 dark:text-slate-300">
                    <span class="font-semibold">Keluhan / Alasan:</span> {{ $encounter->reason_text }}
                </div>
            @endif
        </x-ui.card>

        {{-- Transisi Status HL7 FHIR R4 --}}
        <x-ui.card title="Transisi Status FHIR R4" subtitle="State machine tervalidasi sesuai kelas layanan">
            @if ($allowedTransitions === [])
                <p class="text-xs text-slate-500">Kunjungan berada pada status terminal ({{ $encounter->status->label() }}).</p>
            @else
                <form method="POST" action="{{ route('admission.clinical.encounters.update-status', $encounter) }}" class="space-y-3" x-data="{ target: '{{ $allowedTransitions[0]->value }}' }">
                    @csrf
                    @method('PATCH')
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Status Tujuan</label>
                        <select name="status" x-model="target" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            @foreach ($allowedTransitions as $transition)
                                <option value="{{ $transition->value }}">{{ $transition->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div x-show="target === 'finished'">
                        <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Kondisi Pulang (Discharge Disposition)</label>
                        <select name="discharge_disposition" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            <option value="home">Pulang ke Rumah (home)</option>
                            <option value="referred">Dirujuk ke Faskes Lain (other-hcf)</option>
                            <option value="aps">Atas Permintaan Sendiri / APS (aadvice)</option>
                            <option value="deceased">Meninggal Dunia (exp)</option>
                            <option value="other">Lainnya (oth)</option>
                        </select>
                    </div>
                    <div x-show="target === 'cancelled'">
                        <label class="mb-1 block text-xs font-semibold text-rose-700 dark:text-rose-300">Alasan Pembatalan *</label>
                        <input name="cancel_reason" placeholder="Wajib diisi saat membatalkan..." class="block min-h-[40px] w-full rounded-xl border border-rose-300 bg-white px-3 text-xs dark:border-rose-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center text-xs">Perbarui Status FHIR</x-ui.button>
                </form>
            @endif
        </x-ui.card>
    </div>

    @if (! $encounter->status->isTerminal())
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            {{-- Transfer Lokasi / Bed --}}
            <x-ui.card title="Transfer Lokasi / Bed" subtitle="{{ $encounter->class->value === 'RI' ? 'Bed lama otomatis menjadi Housekeeping (H) dan bed baru menjadi Occupied (O)' : 'Pindahkan pasien ke poli/ruang lain' }}">
                <form method="POST" action="{{ route('admission.clinical.encounters.transfer-location', $encounter) }}" class="space-y-3">
                    @csrf
                    <select name="location_id" required class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">— Pilih Lokasi / Bed Tujuan —</option>
                        @foreach ($transferLocations as $loc)
                            @if ($loc->id !== $encounter->location_id)
                                <option value="{{ $loc->id }}">{{ $loc->parent?->name ? $loc->parent->name.' / ' : '' }}{{ $loc->name }} ({{ $loc->code }})</option>
                            @endif
                        @endforeach
                    </select>
                    <input name="reason" placeholder="Alasan transfer (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <x-ui.button type="submit" variant="secondary" class="text-xs">Pindahkan Lokasi</x-ui.button>
                </form>
            </x-ui.card>

            {{-- Ganti DPJP --}}
            <x-ui.card title="Ganti DPJP" subtitle="Memperbarui DPJP aktif dan menambahkan ke Encounter.participant[]">
                <form method="POST" action="{{ route('admission.clinical.encounters.update-dpjp', $encounter) }}" class="space-y-3">
                    @csrf
                    @method('PATCH')
                    <select name="dpjp_practitioner_id" required class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($practitioners as $prac)
                            <option value="{{ $prac->id }}" @selected($encounter->dpjp_practitioner_id === $prac->id)>{{ $prac->full_name }}</option>
                        @endforeach
                    </select>
                    <x-ui.button type="submit" variant="secondary" class="text-xs">Simpan DPJP Baru</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        {{-- Riwayat Status & Lokasi --}}
        <x-ui.card title="Riwayat Status (statusHistory) &amp; Lokasi" subtitle="Audit perjalanan kunjungan HL7 FHIR R4">
            <div class="space-y-4 text-xs">
                <div>
                    <p class="mb-2 font-semibold uppercase tracking-wider text-slate-500">Status History</p>
                    <ul class="space-y-1.5">
                        @foreach ($encounter->status_history ?? [] as $item)
                            <li class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60">
                                <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $item['status'] ?? '-' }}</span>
                                <span class="font-mono tabular-nums text-slate-500">
                                    {{ $item['period']['start'] ?? '-' }}
                                    @if (! empty($item['period']['end']))
                                        &rarr; {{ $item['period']['end'] }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div>
                    <p class="mb-2 font-semibold uppercase tracking-wider text-slate-500">Riwayat Lokasi / Bed</p>
                    <ul class="space-y-1.5">
                        @foreach ($encounter->encounterLocations as $encLoc)
                            <li class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60">
                                <span class="font-medium text-slate-800 dark:text-slate-200">{{ $encLoc->location?->name ?? $encLoc->location_id }} ({{ $encLoc->status }})</span>
                                <span class="font-mono tabular-nums text-slate-500">
                                    {{ $encLoc->started_at?->format('d/m H:i') }} {{ $encLoc->ended_at ? '→ '.$encLoc->ended_at->format('d/m H:i') : '→ Aktif' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </x-ui.card>

        {{-- Preview FHIR R4 JSON --}}
        <x-ui.card title="Payload HL7 FHIR R4 Encounter" subtitle="Format SATUSEHAT Kemenkes RI (zero null fields)">
            <pre class="max-h-96 overflow-auto rounded-xl bg-slate-950 p-3.5 font-mono text-[11px] leading-relaxed text-cyan-300">{{ json_encode($fhirJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </x-ui.card>
    </div>
</div>
@endsection
