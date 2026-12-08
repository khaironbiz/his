@extends('layouts.app')

@section('title', 'Detail Organisasi — ' . $organization->name)
@section('page_title', 'Detail Organisasi (HL7 FHIR R4) — ' . $organization->name)

@section('content')
<div
    x-data="{
        childDrawerOpen: {{ $errors->any() && old('_form_mode') === 'create_child' ? 'true' : 'false' }},
        editDrawerOpen: {{ $errors->any() && old('_form_mode') === 'edit_org' ? 'true' : 'false' }},
        managerDrawerOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create_manager', 'edit_manager'], true) ? 'true' : 'false' }},
        managerMode: '{{ old('_form_mode', 'create_manager') }}',
        managerAction: '{{ old('_manager_action', route('admin.master.organizations.managers.store', $organization)) }}',
        userSearchUrl: '{{ route('admin.master.organizations.managers.search-users', $organization) }}',
        userSearch: {
            query: @js($selectedManagerUserLabel ?? ''),
            selectedLabel: @js($selectedManagerUserLabel ?? ''),
            open: false,
            loading: false,
            results: [],
            timer: null
        },
        managerForm: {
            user_id: '{{ old('user_id', '') }}',
            role_title: '{{ old('role_title', 'head_of_unit') }}',
            custom_title: '{{ old('custom_title', '') }}',
            is_primary: {{ old('is_primary') ? 'true' : 'false' }},
            can_manage_sub_orgs: {{ old('_form_mode') ? (old('can_manage_sub_orgs') ? 'true' : 'false') : 'true' }},
            can_manage_locations: {{ old('_form_mode') ? (old('can_manage_locations') ? 'true' : 'false') : 'true' }},
            can_manage_schedules: {{ old('_form_mode') ? (old('can_manage_schedules') ? 'true' : 'false') : 'true' }},
            can_manage_staff: {{ old('_form_mode') ? (old('can_manage_staff') ? 'true' : 'false') : 'true' }},
            can_approve_pr: {{ old('can_approve_pr') ? 'true' : 'false' }},
            effective_from: '{{ old('effective_from', '') }}',
            effective_to: '{{ old('effective_to', '') }}',
            is_active: {{ old('_form_mode') ? (old('is_active') ? 'true' : 'false') : 'true' }},
            notes: '{{ old('notes', '') }}'
        },
        openCreateManager() {
            this.managerMode = 'create_manager';
            this.managerAction = '{{ route('admin.master.organizations.managers.store', $organization) }}';
            this.managerForm = {
                user_id: '',
                role_title: 'head_of_unit',
                custom_title: '',
                is_primary: false,
                can_manage_sub_orgs: true,
                can_manage_locations: true,
                can_manage_schedules: true,
                can_manage_staff: true,
                can_approve_pr: false,
                effective_from: '',
                effective_to: '',
                is_active: true,
                notes: ''
            };
            this.userSearch = {
                query: '',
                selectedLabel: '',
                open: false,
                loading: false,
                results: [],
                timer: null
            };
            this.managerDrawerOpen = true;
        },
        openEditManager(mgr, updateUrl) {
            this.managerMode = 'edit_manager';
            this.managerAction = updateUrl;
            this.managerForm = {
                user_id: mgr.user_id ?? '',
                role_title: mgr.role_title ?? 'head_of_unit',
                custom_title: mgr.custom_title ?? '',
                is_primary: Boolean(mgr.is_primary),
                can_manage_sub_orgs: Boolean(mgr.can_manage_sub_orgs),
                can_manage_locations: Boolean(mgr.can_manage_locations),
                can_manage_schedules: Boolean(mgr.can_manage_schedules),
                can_manage_staff: Boolean(mgr.can_manage_staff),
                can_approve_pr: Boolean(mgr.can_approve_pr),
                effective_from: mgr.effective_from ? String(mgr.effective_from).slice(0, 10) : '',
                effective_to: mgr.effective_to ? String(mgr.effective_to).slice(0, 10) : '',
                is_active: Boolean(mgr.is_active),
                notes: mgr.notes ?? ''
            };
            const label = mgr.user ? `${mgr.user.name} (${mgr.user.username})` : '';
            this.userSearch = {
                query: label,
                selectedLabel: label,
                open: false,
                loading: false,
                results: [],
                timer: null
            };
            this.managerDrawerOpen = true;
        },
        onUserSearchInput() {
            this.managerForm.user_id = '';
            this.userSearch.selectedLabel = '';
            if (this.userSearch.timer) {
                clearTimeout(this.userSearch.timer);
            }
            const q = (this.userSearch.query || '').trim();
            this.userSearch.open = true;
            if (q.length < 3) {
                this.userSearch.results = [];
                this.userSearch.loading = false;
                return;
            }
            this.userSearch.loading = true;
            this.userSearch.timer = setTimeout(async () => {
                try {
                    const res = await fetch(`${this.userSearchUrl}?q=${encodeURIComponent(q)}`, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) {
                        this.userSearch.results = [];
                        return;
                    }
                    const payload = await res.json();
                    this.userSearch.results = Array.isArray(payload.data) ? payload.data : [];
                } catch (e) {
                    this.userSearch.results = [];
                } finally {
                    this.userSearch.loading = false;
                }
            }, 250);
        },
        selectManagerUser(user) {
            this.managerForm.user_id = user.id;
            const label = `${user.name} (${user.username})`;
            this.userSearch.query = label;
            this.userSearch.selectedLabel = label;
            this.userSearch.open = false;
        },
        clearManagerUser() {
            if (this.userSearch.timer) {
                clearTimeout(this.userSearch.timer);
            }
            this.managerForm.user_id = '';
            this.userSearch.query = '';
            this.userSearch.selectedLabel = '';
            this.userSearch.results = [];
            this.userSearch.loading = false;
            this.userSearch.open = false;
        },
        editAction: '{{ old('_edit_action', route('admin.master.organizations.update', $organization)) }}',
        editForm: {
            code: '{{ old('code', $organization->code) }}',
            type_code: '{{ old('type_code', $organization->type_code->value) }}',
            name: '{{ old('name', $organization->name) }}',
            alias: '{{ old('alias', $organization->alias ?? '') }}',
            parent_id: '{{ old('parent_id', $organization->parent_id ?? '') }}',
            fhir_id: '{{ old('fhir_id', $organization->fhir_id ?? '') }}',
            phone: '{{ old('phone', $organization->phone ?? '') }}',
            email: '{{ old('email', $organization->email ?? '') }}',
            address_line: '{{ old('address_line', $organization->address_line ?? '') }}',
            province_code: '{{ old('province_code', $organization->province_code ?? '') }}',
            city_code: '{{ old('city_code', $organization->city_code ?? '') }}',
            district_code: '{{ old('district_code', $organization->district_code ?? '') }}',
            village_code: '{{ old('village_code', $organization->village_code ?? '') }}',
            postal_code: '{{ old('postal_code', $organization->postal_code ?? '') }}',
            is_active: {{ $organization->is_active ? 'true' : 'false' }}
        },
        fhirModalOpen: false,
        fhirPreview: '',
        openEdit(org, updateUrl) {
            this.editAction = updateUrl;
            this.editForm = {
                code: org.code ?? '',
                type_code: org.type_code ?? 'dept',
                name: org.name ?? '',
                alias: org.alias ?? '',
                parent_id: org.parent_id ?? '',
                fhir_id: org.fhir_id ?? '',
                phone: org.phone ?? '',
                email: org.email ?? '',
                address_line: org.address_line ?? '',
                province_code: org.province_code ?? '',
                city_code: org.city_code ?? '',
                district_code: org.district_code ?? '',
                village_code: org.village_code ?? '',
                postal_code: org.postal_code ?? '',
                is_active: Boolean(org.is_active)
            };
            this.editDrawerOpen = true;
        }
    }"
    class="w-full space-y-5"
>
    {{-- Breadcrumb Hirarki Organisasi --}}
    <nav class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.master.organizations.index') }}" class="font-medium text-sky-600 hover:underline dark:text-cyan-400">
            Semua Organisasi
        </a>
        @foreach ($ancestors as $ancestor)
            <span>/</span>
            <a href="{{ route('admin.master.organizations.show', $ancestor) }}" class="hover:text-sky-600 hover:underline dark:hover:text-cyan-400">
                {{ $ancestor->name }}
            </a>
        @endforeach
        <span>/</span>
        <span class="font-semibold text-slate-900 dark:text-white">{{ $organization->name }}</span>
    </nav>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Detail Organisasi Utama --}}
    <x-ui.card :title="$organization->name" :subtitle="'Kode: ' . $organization->code . ' • HL7 FHIR R4 Organization'">
        <x-slot:actions>
            <a href="{{ route('admin.master.organizations.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kembali
            </a>
            <button
                type="button"
                @click="openEdit(@js($organization), '{{ route('admin.master.organizations.update', $organization) }}')"
                class="cursor-pointer rounded-xl border border-sky-300 px-3 py-2 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
            >
                Edit
            </button>
            <button
                type="button"
                @click="fhirPreview = JSON.stringify(@js($organization->fhir_payload), null, 2); fhirModalOpen = true"
                class="cursor-pointer rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs text-slate-700 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
            >
                FHIR JSON
            </button>
            <x-ui.button variant="primary" @click="childDrawerOpen = true">+ Tambah Sub-Organisasi</x-ui.button>
        </x-slot:actions>

        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Kode Unit</dt>
                <dd class="mt-1 font-mono font-semibold text-sky-600 dark:text-cyan-400">{{ $organization->code }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Tipe HL7 FHIR</dt>
                <dd class="mt-1">
                    <x-ui.badge variant="primary">{{ $organization->type_code->value }} — {{ $organization->type_code->display() }}</x-ui.badge>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Status</dt>
                <dd class="mt-1">
                    <x-ui.badge :variant="$organization->is_active ? 'verified' : 'neutral'">
                        {{ $organization->is_active ? 'ACTIVE' : 'INACTIVE' }}
                    </x-ui.badge>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Induk Organisasi (partOf)</dt>
                <dd class="mt-1 text-xs font-medium text-slate-800 dark:text-slate-200">
                    @if ($organization->parent)
                        <a href="{{ route('admin.master.organizations.show', $organization->parent) }}" class="text-sky-600 hover:underline dark:text-cyan-400">
                            {{ $organization->parent->code }} — {{ $organization->parent->name }}
                        </a>
                    @else
                        Root / Tenant RS
                    @endif
                </dd>
            </div>

            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Alias / Singkatan</dt>
                <dd class="mt-1 text-xs font-medium">{{ $organization->alias ?: '-' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">SATUSEHAT FHIR ID</dt>
                <dd class="mt-1 font-mono text-xs">{{ $organization->fhir_id ?: '-' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Telepon / Email (telecom)</dt>
                <dd class="mt-1 space-y-0.5 text-xs">
                    <p class="font-mono">{{ $organization->phone ?: '-' }}</p>
                    <p class="text-slate-500 dark:text-slate-400">{{ $organization->email ?: '-' }}</p>
                </dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Alamat &amp; Kode Wilayah</dt>
                <dd class="mt-1 space-y-0.5 text-xs">
                    <p>{{ $organization->address_line ?: '-' }}</p>
                    @php
                        $wilayah = array_filter([
                            $organization->province_code ? 'Prov: ' . $organization->province_code : null,
                            $organization->city_code ? 'Kab: ' . $organization->city_code : null,
                            $organization->district_code ? 'Kec: ' . $organization->district_code : null,
                            $organization->village_code ? 'Kel: ' . $organization->village_code : null,
                            $organization->postal_code ? 'Pos: ' . $organization->postal_code : null,
                        ]);
                    @endphp
                    @if ($wilayah !== [])
                        <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ implode(' • ', $wilayah) }}</p>
                    @endif
                </dd>
            </div>
        </dl>
    </x-ui.card>

    {{-- Manajemen Manager / Penanggung Jawab Organisasi --}}
    <x-ui.card
        :title="'Manager & Penanggung Jawab Organisasi (' . $organization->managers->count() . ')'"
        subtitle="Penunjukan Kepala Instalasi, Kepala Unit, Kepala Ruang, Admin Unit, atau PIC beserta delegasi hak kelola unit & sinkronisasi FHIR Organization.contact[]"
    >
        <x-slot:actions>
            <x-ui.button variant="primary" @click="openCreateManager()">+ Tunjuk Manager Organisasi</x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Staf / User</th>
                        <th class="px-4 py-3">Jabatan Struktural</th>
                        <th class="px-4 py-3">Delegasi Hak Kelola</th>
                        <th class="px-4 py-3">Masa Berlaku &amp; Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($organization->managers as $mgr)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">
                                    {{ $mgr->user?->name ?? '-' }}
                                    @if ($mgr->is_primary)
                                        <span class="ml-1.5 inline-flex items-center rounded-md bg-sky-100 px-1.5 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300">
                                            UTAMA
                                        </span>
                                    @endif
                                </p>
                                <p class="font-mono text-xs text-slate-500 dark:text-slate-400">
                                    {{ $mgr->user?->username ?? '-' }} • {{ $mgr->user?->email ?? '-' }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $mgr->displayTitle() }}</p>
                                <p class="font-mono text-[11px] text-slate-400">{{ $mgr->role_title->value }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @if ($mgr->can_manage_sub_orgs)
                                        <x-ui.badge variant="primary">Sub-Org</x-ui.badge>
                                    @endif
                                    @if ($mgr->can_manage_locations)
                                        <x-ui.badge variant="primary">Lokasi/Bed</x-ui.badge>
                                    @endif
                                    @if ($mgr->can_manage_schedules)
                                        <x-ui.badge variant="primary">Jadwal</x-ui.badge>
                                    @endif
                                    @if ($mgr->can_manage_staff)
                                        <x-ui.badge variant="primary">Staf Unit</x-ui.badge>
                                    @endif
                                    @if ($mgr->can_approve_pr)
                                        <x-ui.badge variant="warn">Approve PR</x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if ($mgr->isCurrentlyEffective())
                                        <x-ui.badge variant="verified">EFEKTIF</x-ui.badge>
                                    @elseif (! $mgr->is_active)
                                        <x-ui.badge variant="neutral">NONAKTIF</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="warn">DI LUAR PERIODE</x-ui.badge>
                                    @endif
                                </div>
                                <p class="mt-1 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ $mgr->effective_from?->format('Y-m-d') ?? '∞' }} s/d {{ $mgr->effective_to?->format('Y-m-d') ?? '∞' }}
                                </p>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEditManager(@js($mgr), '{{ route('admin.master.organizations.managers.update', [$organization, $mgr]) }}')"
                                        class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('admin.master.organizations.managers.toggle', [$organization, $mgr]) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="cursor-pointer rounded-lg border border-amber-300 px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-500/40 dark:text-amber-300 dark:hover:bg-amber-500/10">
                                            {{ $mgr->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.master.organizations.managers.destroy', [$organization, $mgr]) }}" class="inline" onsubmit="return confirm('Cabut penugasan manager ini dari organisasi?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="cursor-pointer rounded-lg border border-rose-300 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300 dark:hover:bg-rose-500/10">
                                            Cabut
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-xs text-slate-400">
                                Belum ada manager / penanggung jawab yang ditunjuk untuk organisasi ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Daftar Organization Child (Sub-Organisasi) --}}
    <x-ui.card
        :title="'Organization Child / Sub-Organisasi (' . $organization->children->count() . ')'"
        :subtitle="'Daftar unit / departemen yang berada langsung di bawah ' . $organization->name . ' (FHIR partOf)'"
    >
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Sub-Organisasi</th>
                        <th class="px-4 py-3">Tipe HL7 FHIR</th>
                        <th class="px-4 py-3">Sub-Unit (Nested Child)</th>
                        <th class="px-4 py-3">Status / FHIR ID</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($organization->children as $child)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">
                                    <a href="{{ route('admin.master.organizations.show', $child) }}" class="hover:text-sky-600 dark:hover:text-cyan-400">
                                        {{ $child->name }}
                                    </a>
                                </p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">
                                    {{ $child->code }}
                                    @if ($child->alias)
                                        <span class="text-slate-400">• {{ $child->alias }}</span>
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge variant="primary">{{ $child->type_code->value }} — {{ $child->type_code->display() }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($child->children->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($child->children as $grandChild)
                                            <a
                                                href="{{ route('admin.master.organizations.show', $grandChild) }}"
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
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.badge :variant="$child->is_active ? 'verified' : 'neutral'">
                                        {{ $child->is_active ? 'ACTIVE' : 'INACTIVE' }}
                                    </x-ui.badge>
                                    @if ($child->fhir_id)
                                        <span class="font-mono text-[11px] text-slate-500">{{ $child->fhir_id }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="{{ route('admin.master.organizations.show', $child) }}"
                                        class="rounded-lg border border-emerald-300 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300 dark:hover:bg-emerald-500/10"
                                    >
                                        Detail
                                    </a>
                                    <button
                                        type="button"
                                        @click="openEdit(@js($child), '{{ route('admin.master.organizations.update', $child) }}')"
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
                            <td colspan="5" class="py-8 text-center text-xs text-slate-500">
                                Belum ada organization child di bawah <strong>{{ $organization->name }}</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Tambah Sub-Organisasi langsung di bawah organisasi ini --}}
    <x-ui.drawer name="childDrawerOpen" :title="'Tambah Sub-Organisasi di Bawah ' . $organization->name">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.master.organizations.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_form_mode" value="create_child">
            <input type="hidden" name="return_to" value="{{ route('admin.master.organizations.show', $organization, false) }}">
            <input type="hidden" name="parent_id" value="{{ $organization->id }}">
            <input type="hidden" name="is_active" value="1">

            <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-3 py-2 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200">
                Induk (partOf): <strong class="font-mono">{{ $organization->code }}</strong> — {{ $organization->name }}
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Sub-Unit *</label>
                    <input name="code" value="{{ old('code') }}" required placeholder="mis. POLI-ANAK" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe HL7 FHIR *</label>
                    <select name="type_code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(old('type_code', 'dept') === $type->value)>
                                {{ $type->value }} — {{ $type->labelId() }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Sub-Organisasi *</label>
                <input name="name" value="{{ old('name') }}" required placeholder="mis. Poliklinik Anak" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="alias" value="{{ old('alias') }}" placeholder="Alias / Singkatan" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="fhir_id" value="{{ old('fhir_id') }}" placeholder="SATUSEHAT FHIR ID (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="phone" value="{{ old('phone') }}" placeholder="Telepon Unit" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="email" type="email" value="{{ old('email') }}" placeholder="Email Unit" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                Simpan Sub-Organisasi &amp; Generate FHIR JSON
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Slide-over Drawer: Edit Organisasi (Parent maupun Child) --}}
    <x-ui.drawer name="editDrawerOpen" title="Edit Organisasi (HL7 FHIR R4)">
        @if ($errors->any() && old('_form_mode') === 'edit_org')
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" :action="editAction" class="space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="_form_mode" value="edit_org">
            <input type="hidden" name="_edit_action" :value="editAction">
            <input type="hidden" name="return_to" value="{{ route('admin.master.organizations.show', $organization, false) }}">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Unit *</label>
                    <input name="code" x-model="editForm.code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe HL7 FHIR *</label>
                    <select name="type_code" x-model="editForm.type_code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->value }} — {{ $type->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Resmi Organisasi / Unit *</label>
                <input name="name" x-model="editForm.name" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Alias / Singkatan</label>
                    <input name="alias" x-model="editForm.alias" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Induk Organisasi (partOf)</label>
                    <select name="parent_id" x-model="editForm.parent_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Root / Langsung di Bawah RS --</option>
                        @foreach ($allOrganizations as $orgOption)
                            <option value="{{ $orgOption->id }}">{{ $orgOption->code }} — {{ $orgOption->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="phone" x-model="editForm.phone" placeholder="Telepon Unit (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="email" type="email" x-model="editForm.email" placeholder="Email Unit (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="fhir_id" x-model="editForm.fhir_id" placeholder="SATUSEHAT FHIR ID (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="editForm.is_active" class="rounded border-slate-300 text-sky-600">
                    Status Aktif (FHIR active)
                </label>
            </div>

            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Alamat &amp; Kode Wilayah SATUSEHAT (Opsional)</p>
                <input name="address_line" x-model="editForm.address_line" placeholder="Alamat Gedung / Lantai" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <div class="grid grid-cols-2 gap-2">
                    <input name="province_code" x-model="editForm.province_code" placeholder="Kode Prov (31)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="city_code" x-model="editForm.city_code" placeholder="Kode Kab/Kota (3171)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="district_code" x-model="editForm.district_code" placeholder="Kode Kec" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="village_code" x-model="editForm.village_code" placeholder="Kode Kel/Desa" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                Simpan Perubahan &amp; Perbarui FHIR JSON
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Drawer Tunjuk / Edit Manager Organisasi --}}
    <x-ui.drawer name="managerDrawerOpen" title="Tunjuk / Ubah Manager Organisasi" subtitle="Menunjuk staf sebagai penanggung jawab unit & secara otomatis menyinkronkan peran Manager Organisasi (org_manager) serta FHIR Organization.contact">
        <form method="POST" :action="managerAction" class="space-y-4">
            @csrf
            <template x-if="managerMode === 'edit_manager'">
                <input type="hidden" name="_method" value="PUT">
            </template>
            <input type="hidden" name="_form_mode" :value="managerMode">
            <input type="hidden" name="_manager_action" :value="managerAction">

            <div class="relative" @click.outside="userSearch.open = false">
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">
                    Staf / User RS <span class="font-normal text-slate-400">(ketik min. 3 karakter: nama / username / email)</span>
                </label>
                <input type="hidden" name="user_id" x-model="managerForm.user_id" required>

                <div class="relative mt-1">
                    <input
                        type="text"
                        x-model="userSearch.query"
                        @input="onUserSearchInput()"
                        @focus="userSearch.open = true"
                        autocomplete="off"
                        placeholder="Ketik minimal 3 karakter untuk mencari staf..."
                        class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white pl-3 pr-9 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                    <button
                        type="button"
                        x-show="userSearch.query"
                        @click="clearManagerUser()"
                        title="Hapus pilihan"
                        class="absolute inset-y-0 right-2.5 flex cursor-pointer items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                    >✕</button>
                </div>

                <div
                    x-show="userSearch.open && !managerForm.user_id"
                    x-cloak
                    class="absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900"
                >
                    <template x-if="(userSearch.query || '').trim().length < 3">
                        <div class="px-3 py-2.5 text-xs text-slate-500 dark:text-slate-400">
                            Ketik minimal 3 karakter untuk menampilkan daftar staf / user RS...
                        </div>
                    </template>

                    <template x-if="userSearch.loading">
                        <div class="px-3 py-2.5 text-xs text-sky-600 dark:text-cyan-400">
                            Mencari staf aktif...
                        </div>
                    </template>

                    <template x-if="!userSearch.loading && (userSearch.query || '').trim().length >= 3 && userSearch.results.length === 0">
                        <div class="px-3 py-2.5 text-xs text-slate-500 dark:text-slate-400">
                            Tidak ada staf aktif yang cocok dengan kata kunci tersebut.
                        </div>
                    </template>

                    <template x-for="u in userSearch.results" :key="u.id">
                        <button
                            type="button"
                            @click="selectManagerUser(u)"
                            class="flex w-full cursor-pointer flex-col border-b border-slate-100 px-3 py-2 text-left text-xs last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/70"
                        >
                            <span class="font-semibold text-slate-900 dark:text-white" x-text="u.name"></span>
                            <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                <span x-text="u.username"></span>
                                <template x-if="u.email">
                                    <span> • <span x-text="u.email"></span></span>
                                </template>
                            </span>
                        </button>
                    </template>
                </div>

                <template x-if="managerForm.user_id && userSearch.selectedLabel">
                    <p class="mt-1 text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                        Staf terpilih: <span x-text="userSearch.selectedLabel"></span>
                    </p>
                </template>
                <template x-if="!managerForm.user_id && (userSearch.query || '').trim().length >= 3 && !userSearch.loading">
                    <p class="mt-1 text-[11px] text-amber-600 dark:text-amber-400">
                        Pilih salah satu staf dari daftar hasil pencarian di atas.
                    </p>
                </template>
                @error('user_id') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Jabatan Struktural</label>
                    <select name="role_title" x-model="managerForm.role_title" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($managerRoles as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    @error('role_title') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Label Jabatan Kustom (Opsional)</label>
                    <input name="custom_title" x-model="managerForm.custom_title" placeholder="mis. Ka. Instalasi Rawat Jalan" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku Mulai (Opsional)</label>
                    <input type="date" name="effective_from" x-model="managerForm.effective_from" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku Sampai (Opsional)</label>
                    <input type="date" name="effective_to" x-model="managerForm.effective_to" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    @error('effective_to') <p class="mt-1 text-xs text-rose-500">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">Delegasi Hak Kelola (Scoped Access)</p>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="can_manage_sub_orgs" value="0">
                        <input type="checkbox" name="can_manage_sub_orgs" value="1" x-model="managerForm.can_manage_sub_orgs" class="rounded border-slate-300 text-sky-600">
                        Kelola Sub-Organisasi
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="can_manage_locations" value="0">
                        <input type="checkbox" name="can_manage_locations" value="1" x-model="managerForm.can_manage_locations" class="rounded border-slate-300 text-sky-600">
                        Kelola Lokasi &amp; Bed Unit
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="can_manage_schedules" value="0">
                        <input type="checkbox" name="can_manage_schedules" value="1" x-model="managerForm.can_manage_schedules" class="rounded border-slate-300 text-sky-600">
                        Kelola Jadwal &amp; Slot Unit
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="can_manage_staff" value="0">
                        <input type="checkbox" name="can_manage_staff" value="1" x-model="managerForm.can_manage_staff" class="rounded border-slate-300 text-sky-600">
                        Kelola Staf / Praktisi Unit
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 sm:col-span-2">
                        <input type="hidden" name="can_approve_pr" value="0">
                        <input type="checkbox" name="can_approve_pr" value="1" x-model="managerForm.can_approve_pr" class="rounded border-slate-300 text-amber-600">
                        Approval Usulan Pembelian (PR) Pengadaan Unit
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap gap-4">
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_primary" value="0">
                    <input type="checkbox" name="is_primary" value="1" x-model="managerForm.is_primary" class="rounded border-slate-300 text-sky-600">
                    Jadikan Penanggung Jawab Utama
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="managerForm.is_active" class="rounded border-slate-300 text-sky-600">
                    Status Penugasan Aktif
                </label>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan / SK Penunjukan (Opsional)</label>
                <textarea name="notes" x-model="managerForm.notes" rows="2" placeholder="mis. SK Direktur No. 123/RS/2026" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"></textarea>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full" x-bind:disabled="!managerForm.user_id">
                Simpan Penugasan Manager
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Modal Preview FHIR JSON --}}
    <div x-show="fhirModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div @click="fhirModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">HL7 FHIR R4 — Organization JSON</h3>
                <button type="button" @click="fhirModalOpen = false" class="cursor-pointer text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white">Tutup (ESC)</button>
            </div>
            <pre class="max-h-[70vh] overflow-auto bg-slate-950 p-4 font-mono text-xs text-cyan-300" x-text="fhirPreview"></pre>
        </div>
    </div>
</div>
@endsection
