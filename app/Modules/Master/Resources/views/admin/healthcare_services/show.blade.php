@extends('layouts.app')

@section('title', 'Detail Layanan — ' . $service->name)
@section('page_title', 'Detail Layanan Kesehatan (HL7 FHIR R4) — ' . $service->name)

@section('content')
@php
    $dayOptions = [
        'mon' => 'Sen',
        'tue' => 'Sel',
        'wed' => 'Rab',
        'thu' => 'Kam',
        'fri' => 'Jum',
        'sat' => 'Sab',
        'sun' => 'Min',
    ];
    $dayNumberMap = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
    $availableLocationsJson = $availableLocations->map(static fn ($loc) => [
        'id' => $loc->id,
        'code' => $loc->code,
        'name' => $loc->name,
        'physical_type' => $loc->physical_type->value,
        'physical_label' => $loc->physical_type->labelId(),
        'organization_id' => $loc->organization_id ?? '',
        'organization_name' => $loc->organization?->name ?? '-',
        'parent_name' => $loc->parent?->name ?? '',
    ])->values();
    $initialAvailableTimes = collect($service->available_times ?? [])->map(static fn ($slot) => [
        'daysOfWeek' => array_values($slot['daysOfWeek'] ?? []),
        'allDay' => (bool) ($slot['allDay'] ?? false),
        'availableStartTime' => isset($slot['availableStartTime']) ? substr((string) $slot['availableStartTime'], 0, 5) : '08:00',
        'availableEndTime' => isset($slot['availableEndTime']) ? substr((string) $slot['availableEndTime'], 0, 5) : '16:00',
    ])->values()->all();
    $initialNotAvailable = collect($service->not_available ?? [])->map(static fn ($entry) => [
        'description' => (string) ($entry['description'] ?? ''),
        'start' => (string) ($entry['during']['start'] ?? ''),
        'end' => (string) ($entry['during']['end'] ?? ''),
    ])->values()->all();
@endphp

<div
    x-data="{
        tab: '{{ $activeTab }}',
        editInfoOpen: false,
        attachLocationOpen: false,
        editLocationOpen: false,
        editLocationAction: '',
        editLocationName: '',
        locFilterQuery: '',
        locFilterOrg: '',
        locFilterType: '',
        availableLocations: {{ Illuminate\Support\Js::from($availableLocationsJson) }},
        attachForm: {
            location_id: '',
            location_role: 'primary_service',
            is_primary: {{ $service->serviceLocations->where('is_active', true)->isEmpty() ? 'true' : 'false' }},
            is_active: true,
            sort_order: {{ ($service->serviceLocations->max('sort_order') ?? 0) + 10 }},
            effective_from: '',
            effective_to: '',
            notes: ''
        },
        editMappingForm: {
            location_role: 'primary_service',
            is_primary: false,
            is_active: true,
            sort_order: 0,
            effective_from: '',
            effective_to: '',
            notes: ''
        },
        availableTimes: {{ Illuminate\Support\Js::from($initialAvailableTimes) }},
        notAvailable: {{ Illuminate\Support\Js::from($initialNotAvailable) }},
        get filteredAvailableLocations() {
            const q = this.locFilterQuery.trim().toLowerCase();
            return this.availableLocations.filter(l => {
                if (this.locFilterOrg && l.organization_id !== this.locFilterOrg) return false;
                if (this.locFilterType && l.physical_type !== this.locFilterType) return false;
                if (!q) return true;
                return l.code.toLowerCase().includes(q)
                    || l.name.toLowerCase().includes(q)
                    || l.parent_name.toLowerCase().includes(q)
                    || l.organization_name.toLowerCase().includes(q);
            });
        },
        openEditMapping(mapping, url) {
            this.editLocationAction = url;
            this.editLocationName = mapping.location_name;
            this.editMappingForm = {
                location_role: mapping.location_role,
                is_primary: Boolean(mapping.is_primary),
                is_active: Boolean(mapping.is_active),
                sort_order: mapping.sort_order ?? 0,
                effective_from: mapping.effective_from ?? '',
                effective_to: mapping.effective_to ?? '',
                notes: mapping.notes ?? ''
            };
            this.editLocationOpen = true;
        },
        addTimeBlock() {
            this.availableTimes.push({
                daysOfWeek: ['mon', 'tue', 'wed', 'thu', 'fri'],
                allDay: false,
                availableStartTime: '08:00',
                availableEndTime: '14:00'
            });
        },
        removeTimeBlock(idx) {
            this.availableTimes.splice(idx, 1);
        },
        applyHoursPreset(preset) {
            if (preset === 'weekday_morning') {
                this.availableTimes = [
                    { daysOfWeek: ['mon', 'tue', 'wed', 'thu', 'fri'], allDay: false, availableStartTime: '08:00', availableEndTime: '14:00' }
                ];
            } else if (preset === 'two_shift') {
                this.availableTimes = [
                    { daysOfWeek: ['mon', 'tue', 'wed', 'thu', 'fri'], allDay: false, availableStartTime: '08:00', availableEndTime: '14:00' },
                    { daysOfWeek: ['mon', 'tue', 'wed', 'thu', 'fri'], allDay: false, availableStartTime: '16:00', availableEndTime: '20:00' },
                    { daysOfWeek: ['sat'], allDay: false, availableStartTime: '08:00', availableEndTime: '12:00' }
                ];
            } else if (preset === '24_7') {
                this.availableTimes = [
                    { daysOfWeek: ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], allDay: true, availableStartTime: '00:00', availableEndTime: '23:59' }
                ];
            }
        },
        addNotAvailable() {
            this.notAvailable.push({ description: '', start: '', end: '' });
        },
        removeNotAvailable(idx) {
            this.notAvailable.splice(idx, 1);
        }
    }"
    class="w-full space-y-5"
>
    {{-- Breadcrumb --}}
    <nav class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.master.healthcare_services.index') }}" class="font-medium text-sky-600 hover:underline dark:text-cyan-400">
            Layanan Kesehatan (HealthcareService)
        </a>
        <span>/</span>
        <span class="font-semibold text-slate-900 dark:text-white">{{ $service->name }}</span>
    </nav>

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

    {{-- Header Ringkas Layanan --}}
    <x-ui.card :title="$service->name" :subtitle="'Kode: ' . $service->code . ' • HL7 FHIR R4 HealthcareService'">
        <x-slot:actions>
            <a href="{{ route('admin.master.healthcare_services.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kembali
            </a>
            <button type="button" @click="editInfoOpen = true" class="cursor-pointer rounded-xl border border-sky-300 px-3 py-2 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10">
                Edit Info Layanan
            </button>
            <form method="POST" action="{{ route('admin.master.healthcare_services.toggle', $service) }}" class="inline">
                @csrf
                @method('PATCH')
                <input type="hidden" name="return_to" value="{{ route('admin.master.healthcare_services.show', $service, false) }}">
                <button type="submit" class="cursor-pointer rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                    {{ $service->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                </button>
            </form>
        </x-slot:actions>

        <dl class="grid grid-cols-1 gap-3.5 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Kategori &amp; Status</dt>
                <dd class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    <x-ui.badge :variant="$service->category->badgeVariant()">{{ $service->category->label() }}</x-ui.badge>
                    <x-ui.badge :variant="$service->is_active ? 'verified' : 'neutral'">{{ $service->is_active ? 'ACTIVE' : 'INACTIVE' }}</x-ui.badge>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Organisasi Penyelenggara (providedBy)</dt>
                <dd class="mt-1 text-xs font-medium text-slate-800 dark:text-slate-200">
                    @if ($service->organization)
                        <a href="{{ route('admin.master.organizations.show', $service->organization) }}" class="text-sky-600 hover:underline dark:text-cyan-400">
                            {{ $service->organization->code }} — {{ $service->organization->name }}
                        </a>
                    @else
                        Tenant RS (Default)
                    @endif
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Antrean &amp; Bridging BPJS</dt>
                <dd class="mt-1 space-y-0.5 font-mono text-xs text-slate-700 dark:text-slate-300">
                    <p>Prefix: <span class="font-semibold">{{ $service->queue_prefix ?: '-' }}</span></p>
                    <p>BPJS Poli: <span class="font-semibold">{{ $service->bpjs_poli_code ?: '-' }}</span> @if($service->bpjs_subspesialis_code) / {{ $service->bpjs_subspesialis_code }} @endif</p>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Terminologi FHIR / SNOMED-CT</dt>
                <dd class="mt-1 text-xs text-slate-700 dark:text-slate-300">
                    <p>{{ $service->service_type_display ?: '-' }} @if($service->service_type_code)<span class="font-mono text-slate-400">(#{{ $service->service_type_code }})</span>@endif</p>
                    <p class="text-[11px] text-slate-500">{{ $service->specialty_display ?: '-' }} @if($service->specialty_code)<span class="font-mono">({{ $service->specialty_code }})</span>@endif</p>
                </dd>
            </div>
        </dl>
    </x-ui.card>

    {{-- Tab Navigation --}}
    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-2 dark:border-slate-800">
        <button type="button" @click="tab = 'locations'" :class="tab === 'locations' ? 'bg-slate-900 text-white dark:bg-sky-600' : 'bg-white text-slate-600 hover:bg-slate-100 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'" class="cursor-pointer rounded-xl px-4 py-2 text-xs font-semibold transition">
            1. Pemetaan Lokasi ({{ $service->serviceLocations->count() }})
        </button>
        <button type="button" @click="tab = 'hours'" :class="tab === 'hours' ? 'bg-slate-900 text-white dark:bg-sky-600' : 'bg-white text-slate-600 hover:bg-slate-100 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'" class="cursor-pointer rounded-xl px-4 py-2 text-xs font-semibold transition">
            2. Jam Operasional &amp; Pengecualian ({{ count($service->available_times ?? []) }})
        </button>
        <button type="button" @click="tab = 'staff'" :class="tab === 'staff' ? 'bg-slate-900 text-white dark:bg-sky-600' : 'bg-white text-slate-600 hover:bg-slate-100 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'" class="cursor-pointer rounded-xl px-4 py-2 text-xs font-semibold transition">
            3. Praktisi &amp; Jadwal Terkait ({{ $service->practitionerRoles->count() }})
        </button>
        <button type="button" @click="tab = 'fhir'" :class="tab === 'fhir' ? 'bg-slate-900 text-white dark:bg-sky-600' : 'bg-white text-slate-600 hover:bg-slate-100 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'" class="cursor-pointer rounded-xl px-4 py-2 text-xs font-semibold transition">
            4. Integrasi &amp; FHIR R4 JSON
        </button>
    </div>

    {{-- TAB 1: Pemetaan Lokasi (healthcare_service_locations) --}}
    <div x-show="tab === 'locations'" x-cloak>
        <x-ui.card title="Pemetaan Lokasi Fisik Layanan (healthcare_service_locations)" subtitle="Hanya lokasi aktif non-Bed (Bangsal/Kamar/Area/Lantai/Gedung). Maksimal 1 Lokasi Utama aktif per layanan.">
            <x-slot:actions>
                <x-ui.button variant="primary" @click="attachLocationOpen = true">+ Petakan Lokasi Baru</x-ui.button>
            </x-slot:actions>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                    <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-3 pr-4">Lokasi Fisik &amp; Hierarki</th>
                            <th class="px-4 py-3">Peran Ruang</th>
                            <th class="px-4 py-3">Urutan &amp; Periode Efektif</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="py-3 pl-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                        @forelse ($service->serviceLocations as $mapping)
                            @php
                                $loc = $mapping->location;
                                $mappingPayload = [
                                    'location_name' => $loc ? ($loc->code . ' — ' . $loc->name) : '-',
                                    'location_role' => $mapping->location_role->value,
                                    'is_primary' => $mapping->is_primary,
                                    'is_active' => $mapping->is_active,
                                    'sort_order' => $mapping->sort_order,
                                    'effective_from' => $mapping->effective_from?->toDateString() ?? '',
                                    'effective_to' => $mapping->effective_to?->toDateString() ?? '',
                                    'notes' => $mapping->notes ?? '',
                                ];
                            @endphp
                            <tr>
                                <td class="py-3 pr-4 align-top">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if ($loc)
                                            <a href="{{ route('admin.master.locations.show', $loc) }}" class="font-medium text-slate-900 hover:text-sky-600 hover:underline dark:text-white dark:hover:text-cyan-400">
                                                {{ $loc->name }}
                                            </a>
                                        @else
                                            <span class="font-medium text-slate-400">Lokasi tidak ditemukan</span>
                                        @endif
                                        @if ($mapping->is_primary)
                                            <span class="rounded bg-sky-600 px-1.5 py-0.5 text-[10px] font-bold text-white dark:bg-cyan-500 dark:text-slate-950">UTAMA</span>
                                        @endif
                                    </div>
                                    @if ($loc)
                                        <p class="mt-0.5 font-mono text-xs text-slate-500 dark:text-slate-400">
                                            {{ $loc->code }} • {{ $loc->physical_type->value }} ({{ $loc->physical_type->labelId() }})
                                            @if ($loc->parent)
                                                <span>• Induk: {{ $loc->parent->name }}</span>
                                            @endif
                                        </p>
                                    @endif
                                    @if ($mapping->notes)
                                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $mapping->notes }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <x-ui.badge :variant="$mapping->location_role->badgeVariant()">
                                        {{ $mapping->location_role->label() }}
                                    </x-ui.badge>
                                </td>
                                <td class="px-4 py-3 align-top font-mono text-xs text-slate-600 dark:text-slate-300">
                                    <p>Urutan: <span class="tabular-nums font-semibold">{{ $mapping->sort_order }}</span></p>
                                    <p class="text-[11px] text-slate-400">
                                        @if ($mapping->effective_from || $mapping->effective_to)
                                            {{ $mapping->effective_from?->format('Y-m-d') ?? '∞' }} s/d {{ $mapping->effective_to?->format('Y-m-d') ?? '∞' }}
                                        @else
                                            Berlaku permanen
                                        @endif
                                    </p>
                                </td>
                                <td class="px-4 py-3 align-top">
                                    <x-ui.badge :variant="$mapping->is_active ? 'verified' : 'neutral'">
                                        {{ $mapping->is_active ? 'ACTIVE' : 'INACTIVE' }}
                                    </x-ui.badge>
                                </td>
                                <td class="py-3 pl-4 text-right align-top">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @if ($mapping->is_active && ! $mapping->is_primary)
                                            <form method="POST" action="{{ route('admin.master.healthcare_services.locations.primary', [$service, $mapping]) }}" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="cursor-pointer rounded-lg border border-sky-300 bg-sky-50 px-2 py-1 text-xs font-medium text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300">
                                                    Jadikan Utama
                                                </button>
                                            </form>
                                        @endif
                                        <button
                                            type="button"
                                            @click="openEditMapping({{ Illuminate\Support\Js::from($mappingPayload) }}, '{{ route('admin.master.healthcare_services.locations.update', [$service, $mapping]) }}')"
                                            class="cursor-pointer rounded-lg border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.master.healthcare_services.locations.toggle', [$service, $mapping]) }}" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="cursor-pointer rounded-lg border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                                {{ $mapping->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.master.healthcare_services.locations.destroy', [$service, $mapping]) }}" class="inline" onsubmit="return confirm('Lepas pemetaan lokasi ini dari layanan?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="cursor-pointer rounded-lg border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-500/30 dark:text-rose-300 dark:hover:bg-rose-500/10">
                                                Lepas
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                    Belum ada lokasi fisik dipetakan. Klik <strong>+ Petakan Lokasi Baru</strong> untuk menautkan ruang/bangsal.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>

    {{-- TAB 2: Jam Operasional Multi-Shift & Pengecualian --}}
    <div x-show="tab === 'hours'" x-cloak>
        <x-ui.card title="Jam Operasional Multi-Shift &amp; Penutupan Sementara" subtitle="Dipetakan otomatis ke HL7 FHIR R4 availableTime[], notAvailable[], dan availabilityExceptions">
            <x-slot:actions>
                <button type="button" @click="applyHoursPreset('weekday_morning')" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">Preset: Sen–Jum Pagi</button>
                <button type="button" @click="applyHoursPreset('two_shift')" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">Preset: 2 Shift + Sabtu</button>
                <button type="button" @click="applyHoursPreset('24_7')" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">Preset: 24/7 IGD/ICU</button>
            </x-slot:actions>

            <form method="POST" action="{{ route('admin.master.healthcare_services.hours.update', $service) }}" class="space-y-6">
                @csrf
                @method('PUT')

                {{-- Multi-Shift Blocks --}}
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Blok Jam Operasional (availableTime[])</h4>
                        <button type="button" @click="addTimeBlock()" class="cursor-pointer rounded-lg border border-sky-300 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300">
                            + Tambah Blok Shift
                        </button>
                    </div>

                    <template x-if="availableTimes.length === 0">
                        <p class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500 dark:border-slate-700">
                            Belum ada blok jam operasional. Klik <strong>+ Tambah Blok Shift</strong> atau pilih Preset di kanan atas.
                        </p>
                    </template>

                    <template x-for="(block, idx) in availableTimes" :key="idx">
                        <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4 dark:border-slate-800 dark:bg-slate-900/50">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200" x-text="'Blok Jadwal #' + (idx + 1)"></span>
                                <button type="button" @click="removeTimeBlock(idx)" class="cursor-pointer text-xs font-medium text-rose-600 hover:underline dark:text-rose-400">Hapus Blok</button>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($dayOptions as $dayCode => $dayLabel)
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300">
                                        <input type="checkbox" :name="'available_times[' + idx + '][daysOfWeek][]'" value="{{ $dayCode }}" x-model="block.daysOfWeek" class="rounded border-slate-300 text-sky-600">
                                        <span>{{ $dayLabel }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="flex flex-wrap items-center gap-4">
                                <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                                    <input type="hidden" :name="'available_times[' + idx + '][allDay]'" value="0">
                                    <input type="checkbox" :name="'available_times[' + idx + '][allDay]'" value="1" x-model="block.allDay" class="rounded border-slate-300 text-sky-600">
                                    Buka 24 Jam (allDay)
                                </label>
                                <div x-show="!block.allDay" class="flex items-center gap-2">
                                    <input type="time" :name="'available_times[' + idx + '][availableStartTime]'" x-model="block.availableStartTime" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                    <span class="text-xs text-slate-400">s/d</span>
                                    <input type="time" :name="'available_times[' + idx + '][availableEndTime]'" x-model="block.availableEndTime" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Not Available Periods --}}
                <div class="space-y-3 border-t border-slate-200 pt-5 dark:border-slate-800">
                    <div class="flex items-center justify-between">
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Penutupan Sementara / Libur (notAvailable[])</h4>
                        <button type="button" @click="addNotAvailable()" class="cursor-pointer rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-300">
                            + Tambah Penutupan
                        </button>
                    </div>

                    <template x-for="(item, idx) in notAvailable" :key="idx">
                        <div class="grid grid-cols-1 gap-2.5 rounded-xl border border-slate-200 p-3.5 sm:grid-cols-12 dark:border-slate-800">
                            <div class="sm:col-span-5">
                                <label class="block text-[11px] font-medium text-slate-500">Alasan Tutup *</label>
                                <input type="text" :name="'not_available[' + idx + '][description]'" x-model="item.description" required placeholder="mis. Renovasi ruang poli / Cuti bersama" class="mt-1 block min-h-[38px] w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-medium text-slate-500">Mulai Tanggal</label>
                                <input type="date" :name="'not_available[' + idx + '][start]'" x-model="item.start" class="mt-1 block min-h-[38px] w-full rounded-lg border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-[11px] font-medium text-slate-500">Sampai Tanggal</label>
                                <input type="date" :name="'not_available[' + idx + '][end]'" x-model="item.end" class="mt-1 block min-h-[38px] w-full rounded-lg border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            </div>
                            <div class="flex items-end justify-end sm:col-span-1">
                                <button type="button" @click="removeNotAvailable(idx)" class="cursor-pointer rounded-lg border border-rose-200 px-2.5 py-2 text-xs text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:text-rose-300">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Availability Exceptions --}}
                <div class="border-t border-slate-200 pt-5 dark:border-slate-800">
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Keterangan Pengecualian Jam Layanan (FHIR availabilityExceptions)</label>
                    <textarea name="availability_exceptions" rows="2" placeholder="mis. Tutup pada hari libur nasional kecuali layanan kegawatdaruratan." class="mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('availability_exceptions', $service->availability_exceptions) }}</textarea>
                </div>

                <div class="flex justify-end">
                    <x-ui.button type="submit" variant="primary">Simpan Jam Operasional &amp; Perbarui FHIR</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>

    {{-- TAB 3: Praktisi & Jadwal Terkait --}}
    <div x-show="tab === 'staff'" x-cloak>
        <x-ui.card title="Praktisi &amp; Jadwal Praktik Terkait" subtitle="Daftar PractitionerRole dan Schedule aktif yang terhubung ke layanan ini">
            <x-slot:actions>
                <a href="{{ route('admin.master.schedules.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                    Kelola Jadwal &amp; Slot →
                </a>
            </x-slot:actions>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                    <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-3 pr-4">Praktisi / PPA</th>
                            <th class="px-4 py-3">Organisasi</th>
                            <th class="px-4 py-3">Jadwal Praktik</th>
                            <th class="py-3 pl-4 text-right">Status Role</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                        @forelse ($service->practitionerRoles as $pr)
                            <tr>
                                <td class="py-3 pr-4 align-top">
                                    <p class="font-medium text-slate-900 dark:text-white">{{ $pr->practitioner?->full_name ?? '-' }}</p>
                                    <p class="text-xs text-slate-500">{{ $pr->practitioner?->profession?->name ?? '-' }} @if($pr->practitioner?->specialty) • {{ $pr->practitioner->specialty }} @endif</p>
                                </td>
                                <td class="px-4 py-3 align-top text-xs text-slate-600 dark:text-slate-300">
                                    {{ $pr->organization?->name ?? '-' }}
                                </td>
                                <td class="px-4 py-3 align-top text-xs">
                                    @forelse ($pr->schedules as $sch)
                                        <div class="mb-1 flex flex-wrap items-center gap-1.5">
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                {{ $dayNumberMap[$sch->day_of_week] ?? $sch->day_of_week }}
                                            </span>
                                            <span class="font-mono text-slate-600 dark:text-slate-300">{{ substr((string) $sch->start_time, 0, 5) }}–{{ substr((string) $sch->end_time, 0, 5) }}</span>
                                            @if ($sch->location)
                                                <span class="text-slate-500">@ {{ $sch->location->name }}</span>
                                            @endif
                                            <x-ui.badge :variant="$sch->is_active ? 'verified' : 'neutral'">{{ $sch->is_active ? 'AKTIF' : 'NONAKTIF' }}</x-ui.badge>
                                        </div>
                                    @empty
                                        <span class="text-slate-400">Belum ada jadwal praktik</span>
                                    @endforelse
                                </td>
                                <td class="py-3 pl-4 text-right align-top">
                                    <x-ui.badge :variant="$pr->is_active ? 'verified' : 'neutral'">{{ $pr->is_active ? 'ACTIVE' : 'INACTIVE' }}</x-ui.badge>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                    Belum ada praktisi yang ditautkan ke layanan ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>

    {{-- TAB 4: Integrasi & FHIR R4 JSON --}}
    <div x-show="tab === 'fhir'" x-cloak>
        <x-ui.card title="HL7 FHIR R4 / SATUSEHAT Payload" subtitle="Sinkron otomatis setiap perubahan layanan, pemetaan lokasi, organisasi, atau nama lokasi">
            <x-slot:actions>
                <a href="{{ route('admin.master.healthcare_services.fhir', $service) }}" target="_blank" class="rounded-xl border border-sky-300 bg-sky-50 px-3 py-2 font-mono text-xs font-medium text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300">
                    Buka Endpoint application/fhir+json ↗
                </a>
            </x-slot:actions>

            <pre class="max-h-[65vh] overflow-auto rounded-xl bg-slate-950 p-4 font-mono text-xs text-cyan-300">{{ json_encode($service->fhir_payload ?? ['resourceType' => 'HealthcareService', 'name' => $service->name], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </x-ui.card>
    </div>

    {{-- Drawer: Petakan Lokasi Baru --}}
    <x-ui.drawer name="attachLocationOpen" title="Petakan Lokasi Fisik ke Layanan (Non-Bed)">
        <form method="POST" action="{{ route('admin.master.healthcare_services.locations.store', $service) }}" class="space-y-4">
            @csrf

            <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-800 dark:bg-slate-900/50">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Filter Lokasi Aktif (Non-Bed)</p>
                <input type="text" x-model="locFilterQuery" placeholder="Cari kode / nama lokasi..." class="block min-h-[36px] w-full rounded-lg border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                <div class="grid grid-cols-2 gap-2">
                    <select x-model="locFilterOrg" class="block min-h-[36px] w-full rounded-lg border border-slate-300 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="">Semua Organisasi</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->name }}</option>
                        @endforeach
                    </select>
                    <select x-model="locFilterType" class="block min-h-[36px] w-full rounded-lg border border-slate-300 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        <option value="">Semua Tipe Fisik</option>
                        @foreach ($physicalTypes as $pt)
                            <option value="{{ $pt->value }}">{{ $pt->value }} — {{ $pt->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Pilih Lokasi Fisik *</label>
                <select name="location_id" x-model="attachForm.location_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">-- Pilih Lokasi --</option>
                    <template x-for="loc in filteredAvailableLocations" :key="loc.id">
                        <option :value="loc.id" x-text="loc.code + ' — ' + loc.name + ' [' + loc.physical_type + ']'"></option>
                    </template>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Peran Ruang *</label>
                    <select name="location_role" x-model="attachForm.location_role" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($locationRoles as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Urutan Tampilan</label>
                    <input type="number" name="sort_order" x-model="attachForm.sort_order" min="0" max="9999" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Berlaku Mulai (opsional)</label>
                    <input type="date" name="effective_from" x-model="attachForm.effective_from" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Berlaku Sampai (opsional)</label>
                    <input type="date" name="effective_to" x-model="attachForm.effective_to" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan Operasional</label>
                <textarea name="notes" x-model="attachForm.notes" rows="2" placeholder="mis. Ruang poli utama lantai 2" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"></textarea>
            </div>

            <div class="flex flex-wrap items-center gap-5">
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_primary" value="0">
                    <input type="checkbox" name="is_primary" value="1" x-model="attachForm.is_primary" class="rounded border-slate-300 text-sky-600">
                    Jadikan Lokasi Utama (Primary)
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="attachForm.is_active" class="rounded border-slate-300 text-sky-600">
                    Aktif
                </label>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">Simpan Pemetaan Lokasi</x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Drawer: Edit Pemetaan Lokasi --}}
    <x-ui.drawer name="editLocationOpen" title="Edit Pemetaan Lokasi">
        <p class="mb-3 rounded-xl bg-slate-100 px-3 py-2 font-mono text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200" x-text="editLocationName"></p>
        <form method="POST" :action="editLocationAction" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Peran Ruang *</label>
                    <select name="location_role" x-model="editMappingForm.location_role" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($locationRoles as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Urutan</label>
                    <input type="number" name="sort_order" x-model="editMappingForm.sort_order" min="0" max="9999" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Berlaku Mulai</label>
                    <input type="date" name="effective_from" x-model="editMappingForm.effective_from" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Berlaku Sampai</label>
                    <input type="date" name="effective_to" x-model="editMappingForm.effective_to" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan</label>
                <textarea name="notes" x-model="editMappingForm.notes" rows="2" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"></textarea>
            </div>

            <div class="flex flex-wrap items-center gap-5">
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_primary" value="0">
                    <input type="checkbox" name="is_primary" value="1" x-model="editMappingForm.is_primary" class="rounded border-slate-300 text-sky-600">
                    Lokasi Utama (Primary)
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="editMappingForm.is_active" class="rounded border-slate-300 text-sky-600">
                    Aktif
                </label>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">Simpan Perubahan Pemetaan</x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Drawer: Edit Info Layanan (tidak mengubah pemetaan lokasi) --}}
    <x-ui.drawer name="editInfoOpen" title="Edit Informasi Layanan Kesehatan">
        <form method="POST" action="{{ route('admin.master.healthcare_services.update', $service) }}" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="sync_locations" value="0">
            <input type="hidden" name="return_to" value="{{ route('admin.master.healthcare_services.show', $service, false) }}">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Layanan *</label>
                    <input name="code" value="{{ old('code', $service->code) }}" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kategori *</label>
                    <select name="category" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->value }}" @selected($service->category === $cat)>{{ $cat->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Layanan *</label>
                <input name="name" value="{{ old('name', $service->name) }}" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Prefix Antrean</label>
                    <input name="queue_prefix" value="{{ old('queue_prefix', $service->queue_prefix) }}" maxlength="12" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Kode Poli BPJS</label>
                    <input name="bpjs_poli_code" value="{{ old('bpjs_poli_code', $service->bpjs_poli_code) }}" maxlength="16" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Subspesialis BPJS</label>
                    <input name="bpjs_subspesialis_code" value="{{ old('bpjs_subspesialis_code', $service->bpjs_subspesialis_code) }}" maxlength="16" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi (providedBy)</label>
                    <select name="organization_id" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Default Tenant RS --</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}" @selected($service->organization_id === $org->id)>{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">SATUSEHAT FHIR ID</label>
                    <input name="fhir_id" value="{{ old('fhir_id', $service->fhir_id) }}" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="phone" value="{{ old('phone', $service->phone) }}" placeholder="Telepon / Ext" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="email" type="email" value="{{ old('email', $service->email) }}" placeholder="Email Layanan" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <textarea name="comment" rows="2" placeholder="Deskripsi singkat layanan" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('comment', $service->comment) }}</textarea>
            <textarea name="extra_details" rows="2" placeholder="Persyaratan / informasi tambahan" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('extra_details', $service->extra_details) }}</textarea>

            <div class="flex flex-wrap items-center gap-5">
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="appointment_required" value="0">
                    <input type="checkbox" name="appointment_required" value="1" @checked($service->appointment_required) class="rounded border-slate-300 text-sky-600">
                    Wajib Janji Temu
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked($service->is_active) class="rounded border-slate-300 text-sky-600">
                    Status Aktif
                </label>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">Simpan Perubahan Info</x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
