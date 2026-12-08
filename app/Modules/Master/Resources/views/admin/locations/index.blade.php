@extends('layouts.app')

@section('title', 'Lokasi & Bed HL7 FHIR')
@section('page_title', 'Master & IAM — Manajemen Lokasi & Bed (HL7 FHIR R4 Location)')

@section('content')
<div
    x-data="{
        locDrawerOpen: {{ $errors->any() ? 'true' : 'false' }},
        isEdit: false,
        formAction: '{{ route('admin.master.locations.store') }}',
        form: {
            code: '{{ old('code', '') }}',
            name: '{{ old('name', '') }}',
            physical_type: '{{ old('physical_type', 'bu') }}',
            encounter_class: '{{ old('encounter_class', '') }}',
            organization_id: '{{ old('organization_id', '') }}',
            parent_id: '{{ old('parent_id', '') }}',
            room_tariff_id: '{{ old('room_tariff_id', '') }}',
            operational_status: '{{ old('operational_status', 'U') }}',
            mode: '{{ old('mode', 'instance') }}',
            fhir_status: '{{ old('fhir_status', 'active') }}',
            fhir_id: '{{ old('fhir_id', '') }}',
            description: '{{ old('description', '') }}',
            longitude: '{{ old('longitude', '') }}',
            latitude: '{{ old('latitude', '') }}',
            altitude: '{{ old('altitude', '') }}'
        },
        openCreate() {
            this.isEdit = false;
            this.formAction = '{{ route('admin.master.locations.store') }}';
            this.form = { code: '', name: '', physical_type: 'bu', encounter_class: '', organization_id: '', parent_id: '', room_tariff_id: '', operational_status: 'U', mode: 'instance', fhir_status: 'active', fhir_id: '', description: '', longitude: '', latitude: '', altitude: '' };
            this.locDrawerOpen = true;
        },
        openEdit(loc, updateUrl) {
            this.isEdit = true;
            this.formAction = updateUrl;
            this.form = {
                code: loc.code ?? '',
                name: loc.name ?? '',
                physical_type: loc.physical_type ?? 'bu',
                encounter_class: loc.encounter_class ?? '',
                organization_id: loc.organization_id ?? '',
                parent_id: loc.parent_id ?? '',
                room_tariff_id: loc.room_tariff_id ?? '',
                operational_status: loc.operational_status ?? 'U',
                mode: loc.mode ?? 'instance',
                fhir_status: loc.fhir_status ?? 'active',
                fhir_id: loc.fhir_id ?? '',
                description: loc.description ?? '',
                longitude: loc.longitude ?? '',
                latitude: loc.latitude ?? '',
                altitude: loc.altitude ?? ''
            };
            this.locDrawerOpen = true;
        }
    }"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Filter & Quick Summary Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <a href="{{ route('admin.master.locations.index') }}" @class([
                'rounded-xl px-3 py-1.5 text-xs font-medium transition-colors',
                'bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950' => $typeFilter === '',
                'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' => $typeFilter !== '',
            ])>Semua ({{ $allLocations->count() }})</a>
            @foreach ($physicalTypes as $pt)
                <a href="{{ route('admin.master.locations.index', ['type' => $pt->value, 'organization_id' => $orgFilter]) }}" @class([
                    'rounded-xl px-3 py-1.5 text-xs font-medium transition-colors',
                    'bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950' => $typeFilter === $pt->value,
                    'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' => $typeFilter !== $pt->value,
                ])>{{ $pt->display() }}</a>
            @endforeach
        </div>

        <x-ui.button variant="primary" @click="openCreate()">+ Tambah Lokasi / Bed</x-ui.button>
    </div>

    <x-ui.card title="Hirarki Lokasi Fisik RS (Gedung → Lantai → Ward → Kamar → Bed)" subtitle="Terhubung ke managingOrganization (HL7 FHIR Organization) &amp; partOf (induk lokasi)">
        <x-slot:actions>
            <form method="GET" action="{{ route('admin.master.locations.index') }}" class="flex flex-wrap items-center gap-2">
                @if ($typeFilter !== '')
                    <input type="hidden" name="type" value="{{ $typeFilter }}">
                @endif
                <select name="organization_id" onchange="this.form.submit()" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Organisasi</option>
                    @foreach ($organizations as $org)
                        <option value="{{ $org->id }}" @selected($orgFilter === $org->id)>{{ $org->code }} — {{ $org->name }}</option>
                    @endforeach
                </select>
            </form>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Lokasi</th>
                        <th class="px-4 py-3">Tipe Fisik</th>
                        <th class="px-4 py-3">Kelas &amp; Tarif Kamar</th>
                        <th class="px-4 py-3">Organisasi / Induk (partOf)</th>
                        <th class="px-4 py-3">Status Operasional (v2-0116)</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($locations as $loc)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">
                                    <a href="{{ route('admin.master.locations.show', $loc) }}" class="hover:text-sky-600 dark:hover:text-cyan-400">
                                        {{ $loc->name }}
                                    </a>
                                    @if (($loc->children_count ?? 0) > 0)
                                        <span class="ml-1.5 inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                            {{ $loc->children_count }} child
                                        </span>
                                    @endif
                                </p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $loc->code }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <x-ui.badge variant="neutral">{{ $loc->physical_type->value }} — {{ $loc->physical_type->display() }}</x-ui.badge>
                                    @if ($loc->encounter_class)
                                        <x-ui.badge :variant="$loc->encounter_class->badgeVariant()">{{ $loc->encounter_class->shortLabel() }}</x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @php($effectiveTariffId = $loc->effectiveRoomTariffId())
                                @php($locTariff = $effectiveTariffId ? ($tariffMap[$effectiveTariffId] ?? null) : null)
                                @if ($locTariff)
                                    <div class="space-y-0.5">
                                        <x-ui.badge :variant="$locTariff->careClass->badgeVariant()">{{ $locTariff->careClass->label() }}</x-ui.badge>
                                        <p class="font-mono font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ $locTariff->formattedAmount() }} <span class="font-sans text-[10px] font-normal text-slate-400">/ malam</span></p>
                                        @if ($loc->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD)
                                            <p class="text-[10px] text-slate-400">Mengikuti ruang {{ $loc->parent?->code ?? 'induk' }}</p>
                                        @endif
                                    </div>
                                @elseif ($loc->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::RO)
                                    <span class="text-slate-400">Non-RI / Belum diatur</span>
                                @elseif ($loc->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD)
                                    <span class="text-slate-400">Ruang induk belum bertarif</span>
                                @else
                                    <span class="text-slate-300 dark:text-slate-600">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                <p class="font-medium text-slate-800 dark:text-slate-200">{{ $loc->organization?->name ?? '-' }}</p>
                                @if ($loc->parent)
                                    <p class="text-[11px] text-slate-400">
                                        partOf:
                                        <a href="{{ route('admin.master.locations.show', $loc->parent) }}" class="hover:text-sky-600 hover:underline dark:hover:text-cyan-400">
                                            {{ $loc->parent->code }} — {{ $loc->parent->name }}
                                        </a>
                                    </p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-ui.badge :variant="$loc->operational_status->badgeVariant()">
                                        {{ $loc->operational_status->value }} — {{ $loc->operational_status->display() }}
                                    </x-ui.badge>
                                    <form method="POST" action="{{ route('admin.master.locations.update-status', $loc) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <select name="operational_status" onchange="this.form.submit()" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-label="Ubah status operasional">
                                            @foreach ($operationalStatuses as $st)
                                                <option value="{{ $st->value }}" @selected($loc->operational_status === $st)>{{ $st->value }} ({{ $st->display() }})</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </div>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="{{ route('admin.master.locations.show', $loc) }}"
                                        class="rounded-lg border border-emerald-300 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300 dark:hover:bg-emerald-500/10"
                                    >
                                        Detail
                                    </a>
                                    <button
                                        type="button"
                                        @click="openEdit(@js($loc), '{{ route('admin.master.locations.update', $loc) }}')"
                                        class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                    >
                                        Edit
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-xs text-slate-500">Belum ada data lokasi/bed. Klik "+ Tambah Lokasi / Bed" untuk mulai membangun hirarki gedung hingga bed.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Tambah / Edit Lokasi HL7 FHIR --}}
    <x-ui.drawer name="locDrawerOpen" title="Lokasi / Bed (HL7 FHIR R4)">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" :action="formAction" class="space-y-4">
            @csrf
            <template x-if="isEdit">
                <input type="hidden" name="_method" value="PUT">
            </template>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Lokasi *</label>
                    <input name="code" x-model="form.code" required placeholder="mis. GD-A-L2-B01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Fisik (HL7) *</label>
                    <select name="physical_type" x-model="form.physical_type" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($physicalTypes as $pt)
                            <option value="{{ $pt->value }}">{{ $pt->value }} — {{ $pt->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lokasi / Bed *</label>
                <input name="name" x-model="form.name" required placeholder="mis. Gedung Utama / Lantai 2 / Ruang Melati / Bed 01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi Pengelola (managingOrganization)</label>
                    <select name="organization_id" x-model="form.organization_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Warisi dari Induk / Root RS --</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Induk Lokasi (partOf)</label>
                    <select name="parent_id" x-model="form.parent_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Root (Gedung / Area Utama) --</option>
                        @foreach ($allLocations as $loc)
                            <option value="{{ $loc->id }}">[{{ $loc->physical_type->display() }}] {{ $loc->code }} — {{ $loc->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div x-show="form.physical_type === 'wa'" x-cloak class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-500/30 dark:bg-emerald-500/10">
                <label class="block text-xs font-semibold text-emerald-900 dark:text-emerald-200">Jenis Encounter Ward (1 Jenis per Ward) *</label>
                <select name="encounter_class" x-model="form.encounter_class" :disabled="form.physical_type !== 'wa'" :required="form.physical_type === 'wa'" class="mt-1.5 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">-- Pilih Jenis Encounter Ward --</option>
                    @foreach ($wardEncounterClasses as $wec)
                        <option value="{{ $wec->value }}">{{ $wec->label() }} ({{ $wec->fhirCode() }})</option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-emerald-800/80 dark:text-emerald-200/80">Pasien dengan jenis kunjungan tertentu hanya dapat ditempatkan di Ward dengan jenis encounter yang sama.</p>
            </div>

            <div x-show="form.physical_type === 'ro'" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                <div class="flex items-center justify-between gap-2">
                    <label class="block text-xs font-semibold text-sky-900 dark:text-cyan-200">Tarif Kamar Rawat Inap (1 Tarif per Ruangan)</label>
                    <a href="{{ route('admin.billing.inpatient_tariffs.index') }}" class="text-[11px] font-medium text-sky-600 hover:underline dark:text-cyan-400">Kelola Master Tarif →</a>
                </div>
                <select name="room_tariff_id" x-model="form.room_tariff_id" :disabled="form.physical_type !== 'ro'" class="mt-1.5 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">-- Non-Rawat Inap / Belum Ditetapkan --</option>
                    @foreach ($roomTariffs as $rt)
                        <option value="{{ $rt->id }}">{{ $rt->displayLabel() }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-[11px] text-sky-800/80 dark:text-cyan-200/80">Setiap ruangan hanya memiliki satu tarif. Seluruh bed di dalam ruangan ini otomatis mengikuti tarif ini.</p>
            </div>

            <div x-show="form.physical_type === 'bd'" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2.5 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                Harga <strong>Bed (bd)</strong> otomatis mengikuti tarif <strong>Ruangan / Kamar (ro)</strong> induk (<code>partOf</code>) dan tidak diatur terpisah.
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status Operasional (v2-0116)</label>
                    <select name="operational_status" x-model="form.operational_status" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($operationalStatuses as $st)
                            <option value="{{ $st->value }}">{{ $st->value }} — {{ $st->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Status FHIR</label>
                    <select name="fhir_status" x-model="form.fhir_status" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="active">active</option>
                        <option value="suspended">suspended</option>
                        <option value="inactive">inactive</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="fhir_id" x-model="form.fhir_id" placeholder="SATUSEHAT Location ID (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <select name="mode" x-model="form.mode" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="instance">instance (Lokasi Spesifik)</option>
                    <option value="kind">kind (Jenis/Kategori)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Deskripsi</label>
                <input name="description" x-model="form.description" placeholder="Keterangan ruangan / fasilitas bed" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Koordinat GPS SATUSEHAT (Opsional — untuk Gedung/Site)</p>
                <div class="grid grid-cols-3 gap-2">
                    <input name="longitude" type="number" step="0.000001" x-model="form.longitude" placeholder="Longitude" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="latitude" type="number" step="0.000001" x-model="form.latitude" placeholder="Latitude" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="altitude" type="number" step="0.1" x-model="form.altitude" placeholder="Altitude" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                <span x-text="isEdit ? 'Simpan Perubahan &amp; Perbarui FHIR JSON' : 'Simpan Lokasi &amp; Generate FHIR JSON'"></span>
            </x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
