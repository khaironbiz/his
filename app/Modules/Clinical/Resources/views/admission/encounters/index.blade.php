@extends('layouts.app')

@section('title', 'Manajemen Kunjungan (Admisi)')
@section('page_title', 'Admisi — Manajemen Kunjungan (HL7 FHIR R4 Encounter)')

@section('content')
<div
    x-data="{
        admitDrawerOpen: {{ $errors->any() || $preselectedPatientId !== '' ? 'true' : 'false' }},
        encounterClass: '{{ old('class', 'RJ') }}',
    }"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- KPI Ringkas --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Kunjungan Hari Ini</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['today_total'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Menunggu Layanan (Arrived)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['arrived'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Aktif / Triase</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['in_progress'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Bed RI Tersedia (Unoccupied)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-amber-600 dark:text-amber-400">{{ $stats['available_beds'] }}</p>
        </div>
    </div>

    <x-ui.card title="Daftar Kunjungan Pasien" subtitle="Pendaftaran RJ (Perawat → Dokter), IGD (Triase → Dokter), Rawat Inap (Okupasi Bed ACID), & Penunjang">
        <x-slot:actions>
            <form method="GET" action="{{ route('admission.clinical.encounters.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="class" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Kelas</option>
                    @foreach ($classes as $cls)
                        <option value="{{ $cls->value }}" @selected($classFilter === $cls->value)>{{ $cls->shortLabel() }}</option>
                    @endforeach
                </select>
                <select name="status" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Status FHIR</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($statusFilter === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="No. Kunjungan / MRN / Nama..."
                    class="h-10 w-48 rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                <x-ui.button type="submit" variant="secondary" class="min-h-[40px] px-3 text-xs">Filter</x-ui.button>
            </form>
            <x-ui.button variant="primary" @click="admitDrawerOpen = true">+ Daftar Kunjungan</x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">No. Kunjungan / Antrean</th>
                        <th class="px-4 py-3">Pasien</th>
                        <th class="px-4 py-3">Kelas &amp; Lokasi</th>
                        <th class="px-4 py-3">DPJP &amp; Penjamin</th>
                        <th class="px-4 py-3">Status FHIR &amp; Tahap</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($encounters as $encounter)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-mono text-xs font-semibold tabular-nums text-sky-600 dark:text-cyan-400">{{ $encounter->encounter_number }}</p>
                                @if ($encounter->queue_number)
                                    <p class="mt-0.5 font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">Antrean: {{ $encounter->queue_number }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $encounter->patient?->full_name ?? '-' }}</p>
                                <p class="font-mono text-xs tabular-nums text-slate-500 dark:text-slate-400">{{ $encounter->patient?->mrn }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $encounter->class->shortLabel() }}</span>
                                <span class="font-mono text-[11px] text-slate-500">({{ $encounter->class->fhirCode() }})</span>
                                <p class="mt-0.5 text-slate-600 dark:text-slate-400">
                                    {{ $encounter->location?->parent?->name ? $encounter->location->parent->name.' → ' : '' }}{{ $encounter->location?->name ?? '-' }}
                                </p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium text-slate-800 dark:text-slate-200">{{ $encounter->dpjp?->full_name ?? '-' }}</p>
                                <p class="text-slate-500 dark:text-slate-400">{{ $encounter->payer?->name ?? 'Umum / Pribadi' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    <x-ui.badge :variant="$encounter->status->badgeVariant()">{{ $encounter->status->value }}</x-ui.badge>
                                    @if ($encounter->care_stage)
                                        <x-ui.badge :variant="$encounter->care_stage->badgeVariant()">{{ $encounter->care_stage->label() }}</x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('admission.clinical.encounters.show', $encounter) }}" class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                        Kelola
                                    </a>
                                    <a href="{{ route('clinical.encounters.fhir', $encounter) }}" target="_blank" class="rounded-lg border border-sky-300 px-2.5 py-1.5 font-mono text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10">
                                        FHIR
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-xs text-slate-500">Belum ada kunjungan terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Registrasi Kunjungan Baru --}}
    <x-ui.drawer name="admitDrawerOpen" title="Pendaftaran Kunjungan Baru (HL7 FHIR Encounter)">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admission.clinical.encounters.store') }}" class="space-y-4">
            @csrf

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Pasien *</label>
                <select name="patient_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">— Pilih Pasien —</option>
                    @foreach ($patients as $patient)
                        <option value="{{ $patient->id }}" @selected(old('patient_id', $preselectedPatientId) === $patient->id)>
                            {{ $patient->mrn }} — {{ $patient->full_name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Kelas Layanan *</label>
                    <select name="class" x-model="encounterClass" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($classes as $cls)
                            <option value="{{ $cls->value }}">{{ $cls->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Prioritas</label>
                    <select name="priority_code" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($priorities as $priority)
                            <option value="{{ $priority->value }}" @selected(old('priority_code', 'R') === $priority->value)>{{ $priority->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">DPJP (Dokter Penanggung Jawab) *</label>
                <select name="dpjp_practitioner_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">— Pilih DPJP —</option>
                    @foreach ($practitioners as $prac)
                        <option value="{{ $prac->id }}" @selected(old('dpjp_practitioner_id') === $prac->id)>
                            {{ $prac->full_name }}{{ $prac->specialty ? ' ('.$prac->specialty.')' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Lokasi dinamis: Bed Unoccupied untuk RI, Poli/Ruang untuk RJ/IGD/Penunjang --}}
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                    <span x-show="encounterClass === 'RI'">Bed Rawat Inap Tersedia (Status: U) *</span>
                    <span x-show="encounterClass !== 'RI'">Poliklinik / Ruang Layanan *</span>
                </label>
                <template x-if="encounterClass === 'RI'">
                    <select name="location_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">— Pilih Bed Rawat Inap (Unoccupied) —</option>
                        @foreach ($availableBeds as $bed)
                            @php($bedTariffId = $bed->effectiveRoomTariffId())
                            @php($bedTariff = $bedTariffId ? ($bedTariffMap[$bedTariffId] ?? null) : null)
                            <option value="{{ $bed->id }}" @selected(old('location_id') === $bed->id)>
                                {{ $bed->parent?->parent?->name ? $bed->parent->parent->name.' / ' : '' }}{{ $bed->parent?->name ? $bed->parent->name.' / ' : '' }}{{ $bed->name }} ({{ $bed->code }})@if ($bedTariff) — [{{ $bedTariff->careClass->label() }} • {{ $bedTariff->formattedAmount() }}/malam]@endif
                            </option>
                        @endforeach
                    </select>
                </template>
                <template x-if="encounterClass !== 'RI'">
                    <select name="location_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">— Pilih Poliklinik / Ruang —</option>
                        @foreach ($outpatientLocations as $loc)
                            <option value="{{ $loc->id }}" @selected(old('location_id') === $loc->id)>
                                {{ $loc->name }} ({{ $loc->code }})
                            </option>
                        @endforeach
                    </select>
                </template>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Penjamin</label>
                    <select name="payer_id" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">Umum / Pribadi</option>
                        @foreach ($payers as $payer)
                            <option value="{{ $payer->id }}" @selected(old('payer_id') === $payer->id)>{{ $payer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">No. SEP / Jaminan</label>
                    <input name="sep_number" value="{{ old('sep_number') }}" placeholder="Opsional (BPJS/Asuransi)" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Asal Masuk</label>
                    <select name="admission_source" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="self" @selected(old('admission_source', 'self') === 'self')>Datang Sendiri</option>
                        <option value="referral" @selected(old('admission_source') === 'referral')>Rujukan Faskes Lain</option>
                        <option value="igd_transfer" @selected(old('admission_source') === 'igd_transfer')>Transfer dari IGD</option>
                        <option value="outpatient_transfer" @selected(old('admission_source') === 'outpatient_transfer')>Transfer dari Poliklinik</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Unit Organisasi (FHIR)</label>
                    <select name="service_provider_id" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">Otomatis dari Lokasi</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}" @selected(old('service_provider_id') === $org->id)>{{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Keluhan Utama / Alasan Kunjungan</label>
                <textarea name="reason_text" rows="2" placeholder="Ringkasan keluhan atau alasan admisi..." class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('reason_text') }}</textarea>
            </div>

            <div class="pt-2">
                <x-ui.button type="submit" variant="primary" class="w-full justify-center">Daftarkan Kunjungan</x-ui.button>
            </div>
        </form>
    </x-ui.drawer>
</div>
@endsection
