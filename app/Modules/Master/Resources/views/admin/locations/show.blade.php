@extends('layouts.app')

@section('title', 'Detail Lokasi — ' . $location->name)
@section('page_title', 'Detail Lokasi (HL7 FHIR R4) — ' . $location->name)

@section('content')
<div
    x-data="{
        childDrawerOpen: {{ $errors->any() && old('_form_mode') === 'create_child' ? 'true' : 'false' }},
        editDrawerOpen: {{ $errors->any() && old('_form_mode') === 'edit_loc' ? 'true' : 'false' }},
        editAction: '{{ old('_edit_action', route('admin.master.locations.update', $location)) }}',
        editForm: {
            code: '{{ old('code', $location->code) }}',
            name: '{{ old('name', $location->name) }}',
            physical_type: '{{ old('physical_type', $location->physical_type->value) }}',
            organization_id: '{{ old('organization_id', $location->organization_id ?? '') }}',
            parent_id: '{{ old('parent_id', $location->parent_id ?? '') }}',
            room_tariff_id: '{{ old('room_tariff_id', $location->room_tariff_id ?? '') }}',
            operational_status: '{{ old('operational_status', $location->operational_status->value) }}',
            mode: '{{ old('mode', $location->mode ?? 'instance') }}',
            fhir_status: '{{ old('fhir_status', $location->fhir_status ?? 'active') }}',
            fhir_id: '{{ old('fhir_id', $location->fhir_id ?? '') }}',
            description: '{{ old('description', $location->description ?? '') }}',
            phone: '{{ old('phone', $location->phone ?? '') }}',
            email: '{{ old('email', $location->email ?? '') }}',
            longitude: '{{ old('longitude', $location->longitude ?? '') }}',
            latitude: '{{ old('latitude', $location->latitude ?? '') }}',
            altitude: '{{ old('altitude', $location->altitude ?? '') }}'
        },
        childPhysicalType: '{{ old('physical_type', $suggestedChildType->value) }}',
        fhirModalOpen: false,
        fhirPreview: '',
        openEdit(loc, updateUrl) {
            this.editAction = updateUrl;
            this.editForm = {
                code: loc.code ?? '',
                name: loc.name ?? '',
                physical_type: loc.physical_type ?? 'bu',
                organization_id: loc.organization_id ?? '',
                parent_id: loc.parent_id ?? '',
                room_tariff_id: loc.room_tariff_id ?? '',
                operational_status: loc.operational_status ?? 'U',
                mode: loc.mode ?? 'instance',
                fhir_status: loc.fhir_status ?? 'active',
                fhir_id: loc.fhir_id ?? '',
                description: loc.description ?? '',
                phone: loc.phone ?? '',
                email: loc.email ?? '',
                longitude: loc.longitude ?? '',
                latitude: loc.latitude ?? '',
                altitude: loc.altitude ?? ''
            };
            this.editDrawerOpen = true;
        }
    }"
    class="w-full space-y-5"
>
    {{-- Breadcrumb Hirarki Lokasi --}}
    <nav class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.master.locations.index') }}" class="font-medium text-sky-600 hover:underline dark:text-cyan-400">
            Semua Lokasi
        </a>
        @foreach ($ancestors as $ancestor)
            <span>/</span>
            <a href="{{ route('admin.master.locations.show', $ancestor) }}" class="hover:text-sky-600 hover:underline dark:hover:text-cyan-400">
                {{ $ancestor->name }}
            </a>
        @endforeach
        <span>/</span>
        <span class="font-semibold text-slate-900 dark:text-white">{{ $location->name }}</span>
    </nav>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Detail Lokasi Utama --}}
    <x-ui.card :title="$location->name" :subtitle="'Kode: ' . $location->code . ' • HL7 FHIR R4 Location'">
        <x-slot:actions>
            <a href="{{ route('admin.master.locations.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kembali
            </a>
            <button
                type="button"
                @click="openEdit(@js($location), '{{ route('admin.master.locations.update', $location) }}')"
                class="cursor-pointer rounded-xl border border-sky-300 px-3 py-2 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
            >
                Edit
            </button>
            <button
                type="button"
                @click="fhirPreview = JSON.stringify(@js($location->fhir_payload), null, 2); fhirModalOpen = true"
                class="cursor-pointer rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs text-slate-700 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
            >
                FHIR JSON
            </button>
            <x-ui.button variant="primary" @click="childDrawerOpen = true">+ Tambah Sub-Lokasi</x-ui.button>
        </x-slot:actions>

        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Kode Lokasi</dt>
                <dd class="mt-1 font-mono font-semibold text-sky-600 dark:text-cyan-400">{{ $location->code }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Tipe Fisik HL7</dt>
                <dd class="mt-1">
                    <x-ui.badge variant="neutral">{{ $location->physical_type->value }} — {{ $location->physical_type->labelId() }}</x-ui.badge>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Status Operasional (v2-0116)</dt>
                <dd class="mt-1 flex flex-wrap items-center gap-2">
                    <x-ui.badge :variant="$location->operational_status->badgeVariant()">
                        {{ $location->operational_status->value }} — {{ $location->operational_status->display() }}
                    </x-ui.badge>
                    <form method="POST" action="{{ route('admin.master.locations.update-status', $location) }}" class="inline">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="return_to" value="{{ route('admin.master.locations.show', $location, false) }}">
                        <select name="operational_status" onchange="this.form.submit()" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-label="Ubah status operasional">
                            @foreach ($operationalStatuses as $st)
                                <option value="{{ $st->value }}" @selected($location->operational_status === $st)>{{ $st->value }} ({{ $st->display() }})</option>
                            @endforeach
                        </select>
                    </form>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Status FHIR &amp; Mode</dt>
                <dd class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                    <x-ui.badge :variant="$location->fhir_status === 'active' ? 'verified' : ($location->fhir_status === 'suspended' ? 'warning' : 'neutral')">
                        {{ strtoupper($location->fhir_status ?? 'active') }}
                    </x-ui.badge>
                    <span class="font-mono text-slate-500 dark:text-slate-400">{{ $location->mode ?? 'instance' }}</span>
                </dd>
            </div>

            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Induk Lokasi (partOf)</dt>
                <dd class="mt-1 text-xs font-medium text-slate-800 dark:text-slate-200">
                    @if ($location->parent)
                        <a href="{{ route('admin.master.locations.show', $location->parent) }}" class="text-sky-600 hover:underline dark:text-cyan-400">
                            {{ $location->parent->code }} — {{ $location->parent->name }}
                        </a>
                    @else
                        Root (Gedung / Area Utama)
                    @endif
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Organisasi Pengelola (managingOrganization)</dt>
                <dd class="mt-1 text-xs font-medium text-slate-800 dark:text-slate-200">
                    @if ($location->organization)
                        <a href="{{ route('admin.master.organizations.show', $location->organization) }}" class="text-sky-600 hover:underline dark:text-cyan-400">
                            {{ $location->organization->code }} — {{ $location->organization->name }}
                        </a>
                    @else
                        -
                    @endif
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">SATUSEHAT FHIR ID</dt>
                <dd class="mt-1 font-mono text-xs">{{ $location->fhir_id ?: '-' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Koordinat GPS &amp; Kontak</dt>
                <dd class="mt-1 space-y-0.5 text-xs">
                    @if ($location->latitude !== null || $location->longitude !== null)
                        <p class="font-mono tabular-nums text-[11px] text-slate-700 dark:text-slate-300">
                            Lat: {{ $location->latitude ?? '-' }}, Lng: {{ $location->longitude ?? '-' }}
                            @if ($location->altitude !== null)
                                • Alt: {{ $location->altitude }}m
                            @endif
                        </p>
                    @else
                        <p class="text-slate-400">GPS: -</p>
                    @endif
                    @if ($location->phone || $location->email)
                        <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400">
                            {{ implode(' • ', array_filter([$location->phone, $location->email])) }}
                        </p>
                    @endif
                </dd>
            </div>

            @if (in_array($location->physical_type, [\App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::RO, \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD], true))
                <div class="rounded-xl border border-sky-200/80 bg-sky-50/40 p-3.5 sm:col-span-2 lg:col-span-4 dark:border-cyan-500/30 dark:bg-cyan-500/5">
                    <dt class="text-xs font-medium text-sky-800 dark:text-cyan-300">
                        {{ $location->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD ? 'Kelas & Tarif Bed (Mengikuti Ruangan Induk)' : 'Kelas & Tarif Kamar Rawat Inap (1 Tarif per Ruangan)' }}
                    </dt>
                    <dd class="mt-1.5 flex flex-wrap items-center gap-3 text-sm">
                        @if ($effectiveTariff)
                            <x-ui.badge :variant="$effectiveTariff->careClass->badgeVariant()">{{ $effectiveTariff->careClass->label() }}</x-ui.badge>
                            <span class="font-mono font-bold tabular-nums text-slate-900 dark:text-white">{{ $effectiveTariff->formattedAmount() }} <span class="font-sans text-xs font-normal text-slate-500">/ malam</span></span>
                            <span class="text-xs text-slate-500 dark:text-slate-400">({{ $effectiveTariff->code }} — {{ $effectiveTariff->name }})</span>
                            @if ($location->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD && $effectiveRoom)
                                <span class="text-xs text-slate-500 dark:text-slate-400">
                                    • Mengikuti ruangan:
                                    <a href="{{ route('admin.master.locations.show', $effectiveRoom) }}" class="font-medium text-sky-600 hover:underline dark:text-cyan-400">{{ $effectiveRoom->code }} — {{ $effectiveRoom->name }}</a>
                                </span>
                            @endif
                        @else
                            <span class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $location->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD ? 'Ruangan induk belum memiliki tarif kamar rawat inap.' : 'Belum ditetapkan (ruang non-rawat inap atau tarif belum dipilih).' }}
                            </span>
                        @endif
                    </dd>
                </div>
            @endif

            @if ($location->description)
                <div class="rounded-xl border border-slate-200/80 p-3.5 sm:col-span-2 lg:col-span-4 dark:border-slate-800">
                    <dt class="text-xs text-slate-400">Deskripsi</dt>
                    <dd class="mt-1 text-xs text-slate-700 dark:text-slate-300">{{ $location->description }}</dd>
                </div>
            @endif
        </dl>
    </x-ui.card>

    {{-- Layanan Kesehatan yang Beroperasi di Lokasi Ini (Reverse Lookup) --}}
    <x-ui.card
        :title="'Layanan Kesehatan di Lokasi Ini (' . $location->serviceLocations->count() . ')'"
        subtitle="Daftar HealthcareService yang dipetakan ke lokasi fisik ini (healthcare_service_locations)"
    >
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2.5 pr-4">Layanan Kesehatan</th>
                        <th class="px-4 py-2.5">Peran Ruang</th>
                        <th class="px-4 py-2.5">Status Pemetaan</th>
                        <th class="py-2.5 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($location->serviceLocations as $sl)
                        <tr>
                            <td class="py-2.5 pr-4">
                                @if ($sl->healthcareService)
                                    <a href="{{ route('admin.master.healthcare_services.show', $sl->healthcareService) }}" class="font-medium text-slate-900 hover:text-sky-600 hover:underline dark:text-white dark:hover:text-cyan-400">
                                        {{ $sl->healthcareService->name }}
                                    </a>
                                    @if ($sl->is_primary)
                                        <span class="ml-1 rounded bg-sky-600 px-1.5 py-0.5 text-[10px] font-bold text-white dark:bg-cyan-500 dark:text-slate-950">UTAMA</span>
                                    @endif
                                    <p class="font-mono text-xs text-slate-500">{{ $sl->healthcareService->code }} • {{ $sl->healthcareService->organization?->name ?? 'Tenant RS' }}</p>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5">
                                <x-ui.badge :variant="$sl->location_role->badgeVariant()">{{ $sl->location_role->label() }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-2.5">
                                <x-ui.badge :variant="$sl->is_active ? 'verified' : 'neutral'">{{ $sl->is_active ? 'ACTIVE' : 'INACTIVE' }}</x-ui.badge>
                            </td>
                            <td class="py-2.5 pl-4 text-right">
                                @if ($sl->healthcareService)
                                    <a href="{{ route('admin.master.healthcare_services.show', ['healthcareService' => $sl->healthcareService, 'tab' => 'locations']) }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-cyan-400">
                                        Kelola Pemetaan →
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-5 text-center text-xs text-slate-500 dark:text-slate-400">
                                Belum ada layanan kesehatan yang dipetakan ke lokasi ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Daftar Location Child (Sub-Lokasi) --}}
    <x-ui.card
        :title="'Location Child / Sub-Lokasi (' . $location->children->count() . ')'"
        :subtitle="'Daftar sub-lokasi fisik yang berada langsung di bawah ' . $location->name . ' (FHIR partOf)'"
    >
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Sub-Lokasi</th>
                        <th class="px-4 py-3">Tipe Fisik</th>
                        <th class="px-4 py-3">Kelas &amp; Tarif</th>
                        <th class="px-4 py-3">Sub-Lokasi (Nested Child)</th>
                        <th class="px-4 py-3">Status Operasional (v2-0116)</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($location->children as $child)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">
                                    <a href="{{ route('admin.master.locations.show', $child) }}" class="hover:text-sky-600 dark:hover:text-cyan-400">
                                        {{ $child->name }}
                                    </a>
                                    @if (($child->children_count ?? 0) > 0)
                                        <span class="ml-1.5 inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                            {{ $child->children_count }} child
                                        </span>
                                    @endif
                                </p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">
                                    {{ $child->code }}
                                    @if ($child->organization)
                                        <span class="text-slate-400">• {{ $child->organization->name }}</span>
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge variant="neutral">{{ $child->physical_type->value }} — {{ $child->physical_type->display() }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @php($childEffectiveTariff = $child->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD ? $effectiveTariff : ($child->room_tariff_id ? ($tariffMap[$child->room_tariff_id] ?? null) : null))
                                @if ($childEffectiveTariff)
                                    <div class="space-y-0.5">
                                        <x-ui.badge :variant="$childEffectiveTariff->careClass->badgeVariant()">{{ $childEffectiveTariff->careClass->label() }}</x-ui.badge>
                                        <p class="font-mono font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ $childEffectiveTariff->formattedAmount() }}</p>
                                        @if ($child->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD)
                                            <p class="text-[10px] text-slate-400">Mengikuti ruang ini</p>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($child->children->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($child->children as $grandChild)
                                            <a
                                                href="{{ route('admin.master.locations.show', $grandChild) }}"
                                                class="inline-flex items-center rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-700 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:border-cyan-400 dark:hover:text-cyan-300"
                                            >
                                                {{ $grandChild->code }} — {{ $grandChild->name }}
                                            </a>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :variant="$child->operational_status->badgeVariant()">
                                        {{ $child->operational_status->value }} — {{ $child->operational_status->display() }}
                                    </x-ui.badge>
                                    <form method="POST" action="{{ route('admin.master.locations.update-status', $child) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="return_to" value="{{ route('admin.master.locations.show', $location, false) }}">
                                        <select name="operational_status" onchange="this.form.submit()" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-label="Ubah status operasional">
                                            @foreach ($operationalStatuses as $st)
                                                <option value="{{ $st->value }}" @selected($child->operational_status === $st)>{{ $st->value }} ({{ $st->display() }})</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </div>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="{{ route('admin.master.locations.show', $child) }}"
                                        class="rounded-lg border border-emerald-300 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300 dark:hover:bg-emerald-500/10"
                                    >
                                        Detail
                                    </a>
                                    <button
                                        type="button"
                                        @click="openEdit(@js($child), '{{ route('admin.master.locations.update', $child) }}')"
                                        class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        @click="fhirPreview = JSON.stringify(@js($child->fhir_payload), null, 2); fhirModalOpen = true"
                                        class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 font-mono text-xs text-slate-700 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
                                    >
                                        FHIR JSON
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-xs text-slate-500">
                                Belum ada location child di bawah <strong>{{ $location->name }}</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Tambah Sub-Lokasi langsung di bawah lokasi ini --}}
    <x-ui.drawer name="childDrawerOpen" :title="'Tambah Sub-Lokasi di Bawah ' . $location->name">
        @if ($errors->any() && old('_form_mode') === 'create_child')
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.master.locations.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_form_mode" value="create_child">
            <input type="hidden" name="return_to" value="{{ route('admin.master.locations.show', $location, false) }}">
            <input type="hidden" name="parent_id" value="{{ $location->id }}">

            <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-2 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200">
                Induk (partOf): <strong class="font-mono">{{ $location->code }}</strong> — {{ $location->name }}
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Sub-Lokasi *</label>
                    <input name="code" value="{{ old('code') }}" required placeholder="mis. GD-A-L2-KM01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Fisik (HL7) *</label>
                    <select name="physical_type" x-model="childPhysicalType" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($physicalTypes as $pt)
                            <option value="{{ $pt->value }}" @selected(old('physical_type', $suggestedChildType->value) === $pt->value)>
                                {{ $pt->value }} — {{ $pt->labelId() }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Sub-Lokasi / Bed *</label>
                <input name="name" value="{{ old('name') }}" required placeholder="mis. Lantai 2 / Bangsal Melati / Kamar 201 / Bed 01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi Pengelola (managingOrganization)</label>
                <select name="organization_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">-- Warisi dari Induk ({{ $location->organization?->name ?? 'Root RS' }}) --</option>
                    @foreach ($organizations as $org)
                        <option value="{{ $org->id }}" @selected(old('organization_id', $location->organization_id) === $org->id)>
                            {{ $org->code }} — {{ $org->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div x-show="childPhysicalType === 'ro'" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                <label class="block text-xs font-semibold text-sky-900 dark:text-cyan-200">Tarif Kamar Rawat Inap (1 Tarif per Ruangan)</label>
                <select name="room_tariff_id" :disabled="childPhysicalType !== 'ro'" class="mt-1.5 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">-- Non-Rawat Inap / Belum Ditetapkan --</option>
                    @foreach ($roomTariffs as $rt)
                        <option value="{{ $rt->id }}" @selected(old('room_tariff_id') === $rt->id)>{{ $rt->displayLabel() }}</option>
                    @endforeach
                </select>
            </div>

            <div x-show="childPhysicalType === 'bd'" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                Harga Bed otomatis mengikuti tarif ruangan induk
                @if ($effectiveTariff)
                    (<strong>{{ $effectiveTariff->careClass->label() }} — {{ $effectiveTariff->formattedAmount() }}/malam</strong>).
                @else
                    .
                @endif
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status Operasional (v2-0116)</label>
                    <select name="operational_status" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($operationalStatuses as $st)
                            <option value="{{ $st->value }}" @selected(old('operational_status', 'U') === $st->value)>
                                {{ $st->value }} — {{ $st->labelId() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status FHIR</label>
                    <select name="fhir_status" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="active" @selected(old('fhir_status', 'active') === 'active')>active</option>
                        <option value="suspended" @selected(old('fhir_status') === 'suspended')>suspended</option>
                        <option value="inactive" @selected(old('fhir_status') === 'inactive')>inactive</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="fhir_id" value="{{ old('fhir_id') }}" placeholder="SATUSEHAT Location ID (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <select name="mode" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="instance" @selected(old('mode', 'instance') === 'instance')>instance (Lokasi Spesifik)</option>
                    <option value="kind" @selected(old('mode') === 'kind')>kind (Jenis/Kategori)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Deskripsi</label>
                <input name="description" value="{{ old('description') }}" placeholder="Keterangan ruangan / fasilitas bed" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                Simpan Sub-Lokasi &amp; Generate FHIR JSON
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Slide-over Drawer: Edit Lokasi (Parent maupun Child) --}}
    <x-ui.drawer name="editDrawerOpen" title="Edit Lokasi / Bed (HL7 FHIR R4)">
        @if ($errors->any() && old('_form_mode') === 'edit_loc')
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" :action="editAction" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form_mode" value="edit_loc">
            <input type="hidden" name="_edit_action" :value="editAction">
            <input type="hidden" name="return_to" value="{{ route('admin.master.locations.show', $location, false) }}">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Lokasi *</label>
                    <input name="code" x-model="editForm.code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Fisik (HL7) *</label>
                    <select name="physical_type" x-model="editForm.physical_type" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($physicalTypes as $pt)
                            <option value="{{ $pt->value }}">{{ $pt->value }} — {{ $pt->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lokasi / Bed *</label>
                <input name="name" x-model="editForm.name" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi Pengelola (managingOrganization)</label>
                    <select name="organization_id" x-model="editForm.organization_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Warisi dari Induk / Root RS --</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Induk Lokasi (partOf)</label>
                    <select name="parent_id" x-model="editForm.parent_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Root (Gedung / Area Utama) --</option>
                        @foreach ($allLocations as $locOption)
                            <option value="{{ $locOption->id }}">[{{ $locOption->physical_type->display() }}] {{ $locOption->code }} — {{ $locOption->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div x-show="editForm.physical_type === 'ro'" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                <label class="block text-xs font-semibold text-sky-900 dark:text-cyan-200">Tarif Kamar Rawat Inap (1 Tarif per Ruangan)</label>
                <select name="room_tariff_id" x-model="editForm.room_tariff_id" :disabled="editForm.physical_type !== 'ro'" class="mt-1.5 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">-- Non-Rawat Inap / Belum Ditetapkan --</option>
                    @foreach ($roomTariffs as $rt)
                        <option value="{{ $rt->id }}">{{ $rt->displayLabel() }}</option>
                    @endforeach
                </select>
            </div>

            <div x-show="editForm.physical_type === 'bd'" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                Harga Bed otomatis mengikuti tarif ruangan induk (<code>partOf</code>) dan tidak dapat diatur terpisah.
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status Operasional (v2-0116)</label>
                    <select name="operational_status" x-model="editForm.operational_status" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($operationalStatuses as $st)
                            <option value="{{ $st->value }}">{{ $st->value }} — {{ $st->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status FHIR</label>
                    <select name="fhir_status" x-model="editForm.fhir_status" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="active">active</option>
                        <option value="suspended">suspended</option>
                        <option value="inactive">inactive</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="fhir_id" x-model="editForm.fhir_id" placeholder="SATUSEHAT Location ID (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <select name="mode" x-model="editForm.mode" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="instance">instance (Lokasi Spesifik)</option>
                    <option value="kind">kind (Jenis/Kategori)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Deskripsi</label>
                <input name="description" x-model="editForm.description" placeholder="Keterangan ruangan / fasilitas bed" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="phone" x-model="editForm.phone" placeholder="Telepon Lokasi (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="email" type="email" x-model="editForm.email" placeholder="Email Lokasi (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Koordinat GPS SATUSEHAT (Opsional — untuk Gedung/Site)</p>
                <div class="grid grid-cols-3 gap-2">
                    <input name="longitude" type="number" step="0.000001" x-model="editForm.longitude" placeholder="Longitude" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="latitude" type="number" step="0.000001" x-model="editForm.latitude" placeholder="Latitude" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="altitude" type="number" step="0.1" x-model="editForm.altitude" placeholder="Altitude" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                Simpan Perubahan &amp; Perbarui FHIR JSON
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Modal Preview FHIR JSON --}}
    <div x-show="fhirModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div @click="fhirModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">HL7 FHIR R4 — Location JSON</h3>
                <button type="button" @click="fhirModalOpen = false" class="cursor-pointer text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white">Tutup (ESC)</button>
            </div>
            <pre class="max-h-[70vh] overflow-auto bg-slate-950 p-4 font-mono text-xs text-cyan-300" x-text="fhirPreview"></pre>
        </div>
    </div>
</div>
@endsection
