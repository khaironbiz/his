@extends('layouts.app')

@section('title', 'Layanan & Poliklinik HL7 FHIR')
@section('page_title', 'Master & IAM — Layanan Kesehatan / Poliklinik (HL7 FHIR R4 HealthcareService)')

@section('content')
@php
    $serviceTypeMap = collect($serviceTypes)->mapWithKeys(static fn ($t) => [
        $t->value => [
            'display' => $t->display(),
            'specialty_code' => $t->defaultSnomedSpecialtyCode(),
            'specialty_display' => $t->defaultSnomedSpecialtyDisplay(),
        ],
    ]);
    $dayOptions = [
        'mon' => 'Sen',
        'tue' => 'Sel',
        'wed' => 'Rab',
        'thu' => 'Kam',
        'fri' => 'Jum',
        'sat' => 'Sab',
        'sun' => 'Min',
    ];
    $assignableLocationsJson = $locations->map(static fn ($loc) => [
        'id' => $loc->id,
        'code' => $loc->code,
        'name' => $loc->name,
        'physical_type' => $loc->physical_type->value,
        'physical_label' => $loc->physical_type->labelId(),
        'parent_name' => $loc->parent?->name,
        'org_name' => $loc->organization?->name,
    ])->values();
@endphp

<div
    x-data="{
        drawerOpen: {{ $errors->any() ? 'true' : 'false' }},
        isEdit: false,
        formAction: '{{ route('admin.master.healthcare_services.store') }}',
        serviceTypeMap: {{ Illuminate\Support\Js::from($serviceTypeMap) }},
        allLocations: {{ Illuminate\Support\Js::from($assignableLocationsJson) }},
        locSearch: '',
        form: {
            code: '{{ old('code', '') }}',
            name: '{{ old('name', '') }}',
            category: '{{ old('category', 'outpatient') }}',
            queue_prefix: '{{ old('queue_prefix', '') }}',
            bpjs_poli_code: '{{ old('bpjs_poli_code', '') }}',
            bpjs_subspesialis_code: '{{ old('bpjs_subspesialis_code', '') }}',
            organization_id: '{{ old('organization_id', '') }}',
            fhir_id: '{{ old('fhir_id', '') }}',
            service_type_code: '{{ old('service_type_code', '') }}',
            service_type_display: '{{ old('service_type_display', '') }}',
            specialty_code: '{{ old('specialty_code', '') }}',
            specialty_display: '{{ old('specialty_display', '') }}',
            comment: '{{ old('comment', '') }}',
            extra_details: '{{ old('extra_details', '') }}',
            phone: '{{ old('phone', '') }}',
            email: '{{ old('email', '') }}',
            appointment_required: {{ old('appointment_required') ? 'true' : 'false' }},
            is_active: {{ old('is_active', '1') ? 'true' : 'false' }},
            location_ids: {{ Illuminate\Support\Js::from(old('location_ids', [])) }},
            available_days: {{ Illuminate\Support\Js::from(old('available_days', [])) }},
            available_all_day: {{ old('available_all_day') ? 'true' : 'false' }},
            available_start_time: '{{ old('available_start_time', '08:00') }}',
            available_end_time: '{{ old('available_end_time', '16:00') }}'
        },
        fhirModalOpen: false,
        fhirPreview: '',
        get filteredLocations() {
            const q = this.locSearch.trim().toLowerCase();
            if (!q) return this.allLocations;
            return this.allLocations.filter(l =>
                l.code.toLowerCase().includes(q) ||
                l.name.toLowerCase().includes(q) ||
                (l.parent_name && l.parent_name.toLowerCase().includes(q)) ||
                (l.org_name && l.org_name.toLowerCase().includes(q))
            );
        },
        applyServiceTypePreset() {
            const preset = this.serviceTypeMap[this.form.service_type_code];
            if (!preset) return;
            this.form.service_type_display = preset.display;
            if (!this.form.specialty_code) {
                this.form.specialty_code = preset.specialty_code;
                this.form.specialty_display = preset.specialty_display;
            }
        },
        openCreate() {
            this.isEdit = false;
            this.locSearch = '';
            this.formAction = '{{ route('admin.master.healthcare_services.store') }}';
            this.form = {
                code: '',
                name: '',
                category: 'outpatient',
                queue_prefix: '',
                bpjs_poli_code: '',
                bpjs_subspesialis_code: '',
                organization_id: '',
                fhir_id: '',
                service_type_code: '',
                service_type_display: '',
                specialty_code: '',
                specialty_display: '',
                comment: '',
                extra_details: '',
                phone: '',
                email: '',
                appointment_required: false,
                is_active: true,
                location_ids: [],
                available_days: ['mon', 'tue', 'wed', 'thu', 'fri'],
                available_all_day: false,
                available_start_time: '08:00',
                available_end_time: '16:00'
            };
            this.drawerOpen = true;
        },
        openEdit(svc, updateUrl) {
            this.isEdit = true;
            this.locSearch = '';
            this.formAction = updateUrl;
            const firstSlot = Array.isArray(svc.available_times) && svc.available_times.length > 0 ? svc.available_times[0] : null;
            this.form = {
                code: svc.code ?? '',
                name: svc.name ?? '',
                category: svc.category ?? 'outpatient',
                queue_prefix: svc.queue_prefix ?? '',
                bpjs_poli_code: svc.bpjs_poli_code ?? '',
                bpjs_subspesialis_code: svc.bpjs_subspesialis_code ?? '',
                organization_id: svc.organization_id ?? '',
                fhir_id: svc.fhir_id ?? '',
                service_type_code: svc.service_type_code ?? '',
                service_type_display: svc.service_type_display ?? '',
                specialty_code: svc.specialty_code ?? '',
                specialty_display: svc.specialty_display ?? '',
                comment: svc.comment ?? '',
                extra_details: svc.extra_details ?? '',
                phone: svc.phone ?? '',
                email: svc.email ?? '',
                appointment_required: Boolean(svc.appointment_required),
                is_active: Boolean(svc.is_active),
                location_ids: Array.isArray(svc.location_ids) ? svc.location_ids : [],
                available_days: firstSlot && Array.isArray(firstSlot.daysOfWeek) ? firstSlot.daysOfWeek : [],
                available_all_day: firstSlot ? Boolean(firstSlot.allDay) : false,
                available_start_time: firstSlot && firstSlot.availableStartTime ? String(firstSlot.availableStartTime).slice(0, 5) : '08:00',
                available_end_time: firstSlot && firstSlot.availableEndTime ? String(firstSlot.availableEndTime).slice(0, 5) : '16:00'
            };
            this.drawerOpen = true;
        }
    }"
    @keydown.escape.window="fhirModalOpen = false"
    class="w-full space-y-5"
>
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

    {{-- KPI Summary --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Layanan / Poliklinik</p>
            <p class="mt-1 font-mono text-2xl font-semibold tabular-nums text-slate-900 dark:text-white">{{ $stats['total'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Layanan Aktif (FHIR active)</p>
            <p class="mt-1 font-mono text-2xl font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['active'] }}</p>
        </div>
        <div class="rounded-2xl border {{ $stats['without_location'] > 0 ? 'border-amber-200 bg-amber-50/40 dark:border-amber-500/30 dark:bg-amber-500/5' : 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900/70' }} p-4 shadow-xs">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Belum Punya Lokasi Aktif</p>
            <p class="mt-1 font-mono text-2xl font-semibold tabular-nums {{ $stats['without_location'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ $stats['without_location'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Wajib Janji Temu (appointmentRequired)</p>
            <p class="mt-1 font-mono text-2xl font-semibold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['appointment_required'] }}</p>
        </div>
    </div>

    <x-ui.card title="Daftar Layanan Kesehatan (HL7 FHIR R4 HealthcareService)" subtitle="Kelola layanan, pemetaan lokasi fisik (non-bed), jam operasional multi-shift, kode BPJS/antrean, dan payload SATUSEHAT">
        <x-slot:actions>
            <a href="{{ route('admin.master.organizations.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                Organisasi FHIR
            </a>
            <a href="{{ route('admin.master.locations.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                Lokasi &amp; Bed
            </a>
            <x-ui.button variant="primary" @click="openCreate()">+ Tambah Layanan FHIR</x-ui.button>
        </x-slot:actions>

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route('admin.master.healthcare_services.index') }}" class="mb-4 flex flex-wrap items-center gap-2.5">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari kode, nama poli/layanan, spesialisasi, atau kode BPJS..."
                class="min-h-[38px] w-full flex-1 rounded-xl border border-slate-300 bg-white px-3 text-xs sm:max-w-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
            >
            <select name="category" class="min-h-[38px] rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <option value="">Semua Kategori Layanan</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->value }}" @selected($selectedCategory === $cat->value)>
                        {{ $cat->label() }} (#{{ $cat->fhirCode() }})
                    </option>
                @endforeach
            </select>
            <select name="organization_id" class="min-h-[38px] rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <option value="">Semua Organisasi</option>
                @foreach ($organizations as $org)
                    <option value="{{ $org->id }}" @selected($selectedOrganization === $org->id)>
                        {{ $org->code }} — {{ $org->name }}
                    </option>
                @endforeach
            </select>
            <select name="status" class="min-h-[38px] rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <option value="">Semua Status</option>
                <option value="active" @selected($selectedStatus === 'active')>Aktif</option>
                <option value="inactive" @selected($selectedStatus === 'inactive')>Nonaktif</option>
                <option value="no_location" @selected($selectedStatus === 'no_location')>Belum Ada Lokasi</option>
            </select>
            <button type="submit" class="min-h-[38px] cursor-pointer rounded-xl bg-slate-900 px-3.5 text-xs font-medium text-white hover:bg-slate-800 dark:bg-sky-600 dark:hover:bg-sky-500">
                Filter
            </button>
            @if ($selectedCategory !== '' || $selectedOrganization !== '' || $selectedStatus !== '' || $search !== '')
                <a href="{{ route('admin.master.healthcare_services.index') }}" class="text-xs font-medium text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">
                    Reset
                </a>
            @endif
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Layanan</th>
                        <th class="px-4 py-3">Kategori &amp; Spesialisasi</th>
                        <th class="px-4 py-3">Organisasi (providedBy)</th>
                        <th class="px-4 py-3">Lokasi Utama &amp; Pemetaan</th>
                        <th class="px-4 py-3">Status &amp; FHIR</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($services as $svc)
                        @php
                            $activeMappings = $svc->serviceLocations->where('is_active', true)->values();
                            $primaryMapping = $activeMappings->firstWhere('is_primary', true) ?? $activeMappings->first();
                            $otherCount = max(0, $activeMappings->count() - ($primaryMapping ? 1 : 0));
                            $svcPayload = [
                                'code' => $svc->code,
                                'name' => $svc->name,
                                'category' => $svc->category->value,
                                'queue_prefix' => $svc->queue_prefix,
                                'bpjs_poli_code' => $svc->bpjs_poli_code,
                                'bpjs_subspesialis_code' => $svc->bpjs_subspesialis_code,
                                'organization_id' => $svc->organization_id,
                                'fhir_id' => $svc->fhir_id,
                                'service_type_code' => $svc->service_type_code,
                                'service_type_display' => $svc->service_type_display,
                                'specialty_code' => $svc->specialty_code,
                                'specialty_display' => $svc->specialty_display,
                                'comment' => $svc->comment,
                                'extra_details' => $svc->extra_details,
                                'phone' => $svc->phone,
                                'email' => $svc->email,
                                'appointment_required' => $svc->appointment_required,
                                'is_active' => $svc->is_active,
                                'location_ids' => $svc->locations->pluck('id')->all(),
                                'available_times' => $svc->available_times ?? [],
                            ];
                        @endphp
                        <tr>
                            <td class="py-3 pr-4 align-top">
                                <p class="font-medium text-slate-900 dark:text-white">
                                    <a href="{{ route('admin.master.healthcare_services.show', $svc) }}" class="hover:text-sky-600 hover:underline dark:hover:text-cyan-400">
                                        {{ $svc->name }}
                                    </a>
                                    @if ($svc->appointment_required)
                                        <span class="ml-1 inline-flex items-center rounded-md bg-sky-100 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">
                                            BOOKING
                                        </span>
                                    @endif
                                </p>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 font-mono text-xs">
                                    <span class="text-sky-600 dark:text-cyan-400">{{ $svc->code }}</span>
                                    @if ($svc->queue_prefix)
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">ANTRE: {{ $svc->queue_prefix }}</span>
                                    @endif
                                    @if ($svc->bpjs_poli_code)
                                        <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">BPJS: {{ $svc->bpjs_poli_code }}</span>
                                    @endif
                                </div>
                                @if ($svc->comment)
                                    <p class="mt-0.5 line-clamp-1 text-xs text-slate-500 dark:text-slate-400">{{ $svc->comment }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top">
                                <x-ui.badge :variant="$svc->category->badgeVariant()">
                                    {{ $svc->category->label() }}
                                </x-ui.badge>
                                @if ($svc->service_type_code || $svc->specialty_code)
                                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">
                                        @if ($svc->service_type_code)
                                            <span class="font-mono text-[11px] text-slate-400">Type {{ $svc->service_type_code }}:</span> {{ $svc->service_type_display }}
                                        @endif
                                    </p>
                                    @if ($svc->specialty_code)
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                            SNOMED <span class="font-mono">{{ $svc->specialty_code }}</span> — {{ $svc->specialty_display }}
                                        </p>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top text-xs text-slate-600 dark:text-slate-300">
                                {{ $svc->organization?->name ?? 'Tenant RS (Default)' }}
                                @if (($svc->practitioner_roles_count ?? 0) > 0)
                                    <p class="mt-0.5 font-mono text-[11px] text-slate-400">
                                        {{ $svc->practitioner_roles_count }} praktisi tertaut
                                    </p>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top">
                                @if ($primaryMapping && $primaryMapping->location)
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2 py-0.5 text-[11px] font-medium text-sky-800 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200">
                                            {{ $primaryMapping->location->name }}
                                            @if ($primaryMapping->is_primary)
                                                <span class="rounded bg-sky-600 px-1 text-[9px] font-bold text-white dark:bg-cyan-500 dark:text-slate-950">UTAMA</span>
                                            @endif
                                        </span>
                                        @if ($otherCount > 0)
                                            <a href="{{ route('admin.master.healthcare_services.show', ['healthcareService' => $svc, 'tab' => 'locations']) }}" class="rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300">
                                                +{{ $otherCount }} lokasi
                                            </a>
                                        @endif
                                    </div>
                                @else
                                    <a href="{{ route('admin.master.healthcare_services.show', ['healthcareService' => $svc, 'tab' => 'locations']) }}" class="inline-flex items-center rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-700 hover:bg-amber-100 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                                        Belum ada lokasi → Petakan
                                    </a>
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.badge :variant="$svc->is_active ? 'verified' : 'neutral'">
                                        {{ $svc->is_active ? 'ACTIVE' : 'INACTIVE' }}
                                    </x-ui.badge>
                                    @if ($svc->fhir_id)
                                        <span class="font-mono text-[11px] text-slate-500">{{ $svc->fhir_id }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 pl-4 text-right align-top">
                                <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                    <a
                                        href="{{ route('admin.master.healthcare_services.show', $svc) }}"
                                        class="rounded-lg border border-sky-300 bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300"
                                    >
                                        Detail &amp; Lokasi
                                    </a>
                                    <button
                                        type="button"
                                        @click="openEdit({{ Illuminate\Support\Js::from($svcPayload) }}, '{{ route('admin.master.healthcare_services.update', $svc) }}')"
                                        class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('admin.master.healthcare_services.toggle', $svc) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                        >
                                            {{ $svc->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <button
                                        type="button"
                                        @click="fhirPreview = JSON.stringify({{ Illuminate\Support\Js::from($svc->fhir_payload ?? ['resourceType' => 'HealthcareService', 'name' => $svc->name]) }}, null, 2); fhirModalOpen = true"
                                        class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-1 font-mono text-xs font-medium text-slate-600 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
                                    >
                                        FHIR
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                Belum ada layanan kesehatan / poliklinik FHIR terdaftar. Klik <strong>+ Tambah Layanan FHIR</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Tambah / Edit HealthcareService HL7 FHIR --}}
    <x-ui.drawer name="drawerOpen" title="Layanan Kesehatan (HL7 FHIR R4 HealthcareService)">
        <form method="POST" :action="formAction" class="space-y-4">
            @csrf
            <template x-if="isEdit">
                <input type="hidden" name="_method" value="PUT">
            </template>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Layanan *</label>
                    <input name="code" x-model="form.code" required placeholder="mis. POLI-INT" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kategori Layanan (HL7) *</label>
                    <select name="category" x-model="form.category" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->value }}">{{ $cat->label() }} (#{{ $cat->fhirCode() }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Resmi Layanan / Poliklinik *</label>
                <input name="name" x-model="form.name" required placeholder="mis. Poliklinik Penyakit Dalam" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Prefix Antrean</label>
                    <input name="queue_prefix" x-model="form.queue_prefix" placeholder="mis. INT" maxlength="12" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Kode Poli BPJS</label>
                    <input name="bpjs_poli_code" x-model="form.bpjs_poli_code" placeholder="mis. INT" maxlength="16" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Subspesialis BPJS</label>
                    <input name="bpjs_subspesialis_code" x-model="form.bpjs_subspesialis_code" placeholder="opsional" maxlength="16" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi Penyelenggara (providedBy)</label>
                    <select name="organization_id" x-model="form.organization_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Default Tenant RS --</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">SATUSEHAT FHIR ID (opsional)</label>
                    <input name="fhir_id" x-model="form.fhir_id" placeholder="UUID / ID SATUSEHAT" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            {{-- HL7 Service Type & SNOMED-CT Specialty --}}
            <div class="space-y-2.5 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Terminologi HL7 Service Type &amp; SNOMED-CT Specialty</p>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Service Type (HL7)</label>
                        <select name="service_type_code" x-model="form.service_type_code" @change="applyServiceTypePreset()" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            <option value="">-- Pilih Tipe Layanan --</option>
                            @foreach ($serviceTypes as $st)
                                <option value="{{ $st->value }}">{{ $st->value }} — {{ $st->display() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Display Service Type</label>
                        <input name="service_type_display" x-model="form.service_type_display" placeholder="otomatis / custom" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Kode Spesialisasi (SNOMED-CT)</label>
                        <input name="specialty_code" x-model="form.specialty_code" placeholder="mis. 419192003" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Display Spesialisasi</label>
                        <input name="specialty_display" x-model="form.specialty_display" placeholder="mis. Internal medicine" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                </div>
            </div>

            {{-- Lokasi Fisik (Non-Bed, searchable) --}}
            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Lokasi Fisik Terkait (Non-Bed)</p>
                    <span class="text-[11px] text-slate-400">Detail peran &amp; primary diatur di halaman Detail</span>
                </div>
                <input
                    type="text"
                    x-model="locSearch"
                    placeholder="Cari kode/nama ruang, bangsal, atau unit..."
                    class="block min-h-[36px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                <div class="max-h-36 space-y-1.5 overflow-y-auto rounded-xl border border-slate-200 p-2.5 dark:border-slate-800">
                    <template x-for="loc in filteredLocations" :key="loc.id">
                        <label class="flex cursor-pointer items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                            <input
                                type="checkbox"
                                name="location_ids[]"
                                :value="loc.id"
                                x-model="form.location_ids"
                                class="rounded border-slate-300 text-sky-600"
                            >
                            <span class="font-mono text-[11px] text-slate-400" x-text="loc.code"></span>
                            <span class="font-medium" x-text="loc.name"></span>
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-500 dark:bg-slate-800 dark:text-slate-400" x-text="loc.physical_type"></span>
                        </label>
                    </template>
                    <p x-show="filteredLocations.length === 0" class="py-2 text-center text-xs text-slate-400">
                        Tidak ada lokasi non-bed aktif yang cocok.
                    </p>
                </div>
            </div>

            {{-- Jam Operasional Cepat --}}
            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Jam Operasional Awal (FHIR availableTime)</p>
                    <span class="text-[11px] text-slate-400">Multi-shift tersedia di halaman Detail</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($dayOptions as $dayCode => $dayLabel)
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-xs text-slate-700 dark:border-slate-700 dark:text-slate-300">
                            <input type="checkbox" name="available_days[]" value="{{ $dayCode }}" x-model="form.available_days" class="rounded border-slate-300 text-sky-600">
                            <span>{{ $dayLabel }}</span>
                        </label>
                    @endforeach
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="available_all_day" value="0">
                    <input type="checkbox" name="available_all_day" value="1" x-model="form.available_all_day" class="rounded border-slate-300 text-sky-600">
                    Buka 24 Jam (allDay = true, mis. IGD / ICU)
                </label>
                <div x-show="!form.available_all_day" class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Jam Buka</label>
                        <input type="time" name="available_start_time" x-model="form.available_start_time" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-medium text-slate-600 dark:text-slate-400">Jam Tutup</label>
                        <input type="time" name="available_end_time" x-model="form.available_end_time" class="mt-1 block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                </div>
            </div>

            {{-- Kontak, Catatan & Status --}}
            <div class="space-y-2.5 border-t border-slate-200 pt-3 dark:border-slate-800">
                <div class="grid grid-cols-2 gap-3">
                    <input name="phone" x-model="form.phone" placeholder="Telepon / Ext (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="email" type="email" x-model="form.email" placeholder="Email Layanan (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <textarea name="comment" x-model="form.comment" rows="2" placeholder="Deskripsi singkat layanan (FHIR comment)" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"></textarea>
                <textarea name="extra_details" x-model="form.extra_details" rows="2" placeholder="Persyaratan / informasi tambahan (FHIR extraDetails)" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"></textarea>

                <div class="flex flex-wrap items-center gap-5 pt-1">
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="appointment_required" value="0">
                        <input type="checkbox" name="appointment_required" value="1" x-model="form.appointment_required" class="rounded border-slate-300 text-sky-600">
                        Wajib Janji Temu (appointmentRequired)
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-sky-600">
                        Status Aktif (FHIR active)
                    </label>
                </div>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                <span x-text="isEdit ? 'Simpan Perubahan & Perbarui FHIR JSON' : 'Simpan Layanan & Generate FHIR JSON'"></span>
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Modal Preview FHIR JSON --}}
    <div x-show="fhirModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div @click="fhirModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">HL7 FHIR R4 — HealthcareService JSON</h3>
                <button type="button" @click="fhirModalOpen = false" class="cursor-pointer text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white">Tutup (ESC)</button>
            </div>
            <pre class="max-h-[70vh] overflow-auto bg-slate-950 p-4 font-mono text-xs text-cyan-300" x-text="fhirPreview"></pre>
        </div>
    </div>
</div>
@endsection
