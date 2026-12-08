@extends('layouts.app')

@section('title', 'Detail Praktisi — ' . $practitioner->formattedName())
@section('page_title', 'Detail Praktisi & Penugasan Unit (HL7 FHIR R4)')

@section('content')
@php
    $activeTab = request('tab', 'profile');
    $credStatus = $practitioner->credentialStatus();
    $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
@endphp

<div
    x-data="{
        tab: '{{ in_array($activeTab, ['profile', 'roles', 'schedules', 'fhir'], true) ? $activeTab : 'profile' }}',
        roleDrawerOpen: false,
        strIsLifetime: {{ old('str_is_lifetime', $practitioner->str_is_lifetime) ? 'true' : 'false' }},
        roleFormAction: '{{ route('admin.master.practitioners.roles.store', $practitioner) }}',
        roleIsEdit: false,
        roleForm: {
            organization_id: '',
            healthcare_service_id: '',
            role_code: 'doctor',
            location_id: '',
            specialty_code: '',
            specialty_display: '',
            effective_from: '',
            effective_to: '',
            phone: '',
            email: '',
            notes: '',
            is_primary: false,
            is_active: true,
        },
        openAddRole() {
            this.roleIsEdit = false;
            this.roleFormAction = '{{ route('admin.master.practitioners.roles.store', $practitioner) }}';
            this.roleForm = {
                organization_id: '',
                healthcare_service_id: '',
                role_code: 'doctor',
                location_id: '',
                specialty_code: '',
                specialty_display: '',
                effective_from: '',
                effective_to: '',
                phone: '',
                email: '',
                notes: '',
                is_primary: false,
                is_active: true,
            };
            this.roleDrawerOpen = true;
        },
        openEditRole(role, actionUrl) {
            this.roleIsEdit = true;
            this.roleFormAction = actionUrl;
            this.roleForm = Object.assign({}, role);
            this.roleDrawerOpen = true;
        }
    }"
    class="w-full space-y-6"
>
    {{-- Header Summary Card --}}
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div class="flex items-start gap-4">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-sky-100 text-base font-bold text-sky-700 dark:bg-sky-950 dark:text-sky-300">
                    {{ mb_strtoupper(mb_substr($practitioner->full_name, 0, 2)) }}
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.master.practitioners.index') }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-sky-400">
                            &larr; Daftar Praktisi
                        </a>
                        <span class="text-slate-300 dark:text-slate-700">/</span>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ $practitioner->profession?->name ?? '-' }}</span>
                    </div>
                    <h1 class="mt-1 text-xl font-bold text-slate-900 dark:text-slate-100">
                        {{ $practitioner->formattedName() }}
                    </h1>
                    <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs">
                        <span class="inline-flex rounded-full border px-2.5 py-0.5 font-medium {{ $credStatus->badgeClasses() }}">
                            {{ $credStatus->label() }}
                        </span>
                        @if ($practitioner->is_active)
                            <span class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                                Aktif
                            </span>
                        @else
                            <span class="inline-flex rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 font-medium text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">
                                Nonaktif
                            </span>
                        @endif
                        @if ($practitioner->ihs_practitioner_id)
                            <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                IHS: {{ $practitioner->ihs_practitioner_id }}
                            </span>
                        @endif
                        @if ($practitioner->bpjs_dpjp_code)
                            <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                DPJP: {{ $practitioner->bpjs_dpjp_code }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <form method="POST" action="{{ route('admin.master.practitioners.toggle', $practitioner) }}">
                    @csrf
                    @method('PATCH')
                    <button
                        type="submit"
                        class="rounded-lg border px-3.5 py-2 text-xs font-semibold transition {{ $practitioner->is_active ? 'border-rose-300 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300 dark:hover:bg-rose-950/50' : 'border-emerald-300 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:text-emerald-300 dark:hover:bg-emerald-950/50' }}"
                    >
                        {{ $practitioner->is_active ? 'Nonaktifkan Praktisi' : 'Aktifkan Praktisi' }}
                    </button>
                </form>
            </div>
        </div>

        {{-- 4-Tab Navigation --}}
        <div class="mt-5 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
            <button
                type="button"
                @click="tab = 'profile'"
                :class="tab === 'profile' ? 'border-sky-600 text-sky-600 dark:border-sky-400 dark:text-sky-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400'"
                class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
            >
                1. Profil &amp; Kredensial
            </button>
            <button
                type="button"
                @click="tab = 'roles'"
                :class="tab === 'roles' ? 'border-sky-600 text-sky-600 dark:border-sky-400 dark:text-sky-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400'"
                class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
            >
                2. Penugasan Unit ({{ $practitioner->practitionerRoles->count() }})
            </button>
            <button
                type="button"
                @click="tab = 'schedules'"
                :class="tab === 'schedules' ? 'border-sky-600 text-sky-600 dark:border-sky-400 dark:text-sky-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400'"
                class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
            >
                3. Jadwal Praktik ({{ $schedules->count() }})
            </button>
            <button
                type="button"
                @click="tab = 'fhir'"
                :class="tab === 'fhir' ? 'border-sky-600 text-sky-600 dark:border-sky-400 dark:text-sky-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400'"
                class="border-b-2 px-4 py-2.5 text-sm font-medium transition"
            >
                4. Integrasi &amp; FHIR R4 JSON
            </button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200">
            <ul class="list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- TAB 1: Profil & Kredensial + Tautan IAM --}}
    <div x-show="tab === 'profile'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <form
            method="POST"
            action="{{ route('admin.master.practitioners.update', $practitioner) }}"
            class="lg:col-span-2 rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-5 dark:border-slate-800 dark:bg-slate-900"
        >
            @csrf
            @method('PUT')
            <input type="hidden" name="is_active" value="{{ $practitioner->is_active ? '1' : '0' }}">

            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Biodata &amp; Kredensial Praktisi</h2>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Gelar Depan</label>
                    <input type="text" name="prefix_title" value="{{ old('prefix_title', $practitioner->prefix_title) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lengkap *</label>
                    <input type="text" name="full_name" required value="{{ old('full_name', $practitioner->full_name) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Gelar Belakang</label>
                    <input type="text" name="suffix_title" value="{{ old('suffix_title', $practitioner->suffix_title) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Profesi (PPA) *</label>
                    <select name="profession_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        @foreach ($professions as $prof)
                            <option value="{{ $prof->id }}" @selected(old('profession_id', $practitioner->profession_id) === $prof->id)>{{ $prof->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kepegawaian</label>
                    <select name="employment_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        @foreach ($employmentTypes as $et)
                            <option value="{{ $et->value }}" @selected(old('employment_type', $practitioner->employment_type?->value ?? 'permanent') === $et->value)>{{ $et->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis Kelamin</label>
                    <select name="gender" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        <option value="">—</option>
                        <option value="male" @selected(old('gender', $practitioner->gender) === 'male')>Laki-laki</option>
                        <option value="female" @selected(old('gender', $practitioner->gender) === 'female')>Perempuan</option>
                        <option value="other" @selected(old('gender', $practitioner->gender) === 'other')>Lainnya</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tanggal Lahir</label>
                    <input type="date" name="birth_date" value="{{ old('birth_date', $practitioner->birth_date?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Telepon Dinas</label>
                    <input type="text" name="phone" value="{{ old('phone', $practitioner->phone) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Email Profesional</label>
                    <input type="email" name="email" value="{{ old('email', $practitioner->email) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Spesialisasi</label>
                    <input type="text" name="specialty" value="{{ old('specialty', $practitioner->specialty) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Spesialisasi (SNOMED / KKI)</label>
                    <input type="text" name="specialty_code" value="{{ old('specialty_code', $practitioner->specialty_code) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-4 dark:border-slate-800 dark:bg-slate-800/40">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">Legalitas STR, SIP &amp; NIK Terenkripsi</h3>
                    @if ($practitioner->maskedNik())
                        <span class="text-xs font-mono text-slate-500 dark:text-slate-400">NIK tersimpan: {{ $practitioner->maskedNik() }}</span>
                    @endif
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nomor STR</label>
                        <input type="text" name="str_number" value="{{ old('str_number', $practitioner->str_number) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Terbit STR</label>
                        <input type="date" name="str_issued_at" value="{{ old('str_issued_at', $practitioner->str_issued_at?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku STR s.d.</label>
                        <input type="date" name="str_valid_until" value="{{ old('str_valid_until', $practitioner->str_valid_until?->format('Y-m-d')) }}" :disabled="strIsLifetime" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                </div>
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="str_is_lifetime" value="1" x-model="strIsLifetime" class="rounded border-slate-300 text-sky-600">
                    STR Berlaku Seumur Hidup (UU Kesehatan No. 17/2023)
                </label>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nomor SIP</label>
                        <input type="text" name="sip_number" value="{{ old('sip_number', $practitioner->sip_number) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Terbit SIP</label>
                        <input type="date" name="sip_issued_at" value="{{ old('sip_issued_at', $practitioner->sip_issued_at?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku SIP s.d.</label>
                        <input type="date" name="sip_valid_until" value="{{ old('sip_valid_until', $practitioner->sip_valid_until?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Perbarui NIK (Kosongkan jika tetap)</label>
                        <input type="text" name="nik" maxlength="16" placeholder="16 digit NIK baru" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">IHS Practitioner ID</label>
                        <input type="text" name="ihs_practitioner_id" value="{{ old('ihs_practitioner_id', $practitioner->ihs_practitioner_id) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode DPJP BPJS</label>
                        <input type="text" name="bpjs_dpjp_code" value="{{ old('bpjs_dpjp_code', $practitioner->bpjs_dpjp_code) }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-sky-600 px-5 py-2 text-sm font-medium text-white hover:bg-sky-700">
                    Simpan Perubahan Profil
                </button>
            </div>
        </form>

        {{-- Right Column: Tautan Akun IAM --}}
        <div class="space-y-6">
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Tautan Akun IAM (Login 3FA)</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Satu akun login IAM hanya dapat ditautkan ke maksimal satu profil praktisi pada RS ini.
                </p>

                @if ($practitioner->user)
                    <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50/70 p-3.5 dark:border-emerald-800/60 dark:bg-emerald-950/30">
                        <div class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $practitioner->user->name }}</div>
                        <div class="text-xs text-slate-600 dark:text-slate-400">{{ '@' . $practitioner->user->username }} • {{ $practitioner->user->email }}</div>
                        <div class="mt-3 flex items-center gap-2">
                            <a href="{{ route('admin.iam.users.show', $practitioner->user) }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-sky-400">
                                Buka Detail Akun IAM &rarr;
                            </a>
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.master.practitioners.link-user', $practitioner) }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Pilih Akun Staf IAM</label>
                        <select name="user_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            <option value="">-- Lepaskan Tautan Akun --</option>
                            @foreach ($linkableUsers as $u)
                                <option value="{{ $u->id }}" @selected($practitioner->user_id === $u->id)>
                                    {{ $u->name }} ({{ '@' . $u->username }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="w-full rounded-lg bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800 dark:bg-sky-600 dark:hover:bg-sky-700">
                        Simpan Tautan Akun IAM
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- TAB 2: Penugasan Unit & Layanan (PractitionerRole) --}}
    <div x-show="tab === 'roles'" x-cloak class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Penugasan Unit &amp; Layanan (HL7 FHIR PractitionerRole)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Satu praktisi dapat bertugas di beberapa unit/poliklinik dengan tepat satu penugasan utama aktif.</p>
            </div>
            <button
                type="button"
                @click="openAddRole()"
                class="inline-flex items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-sky-700"
            >
                + Tambah Penugasan
            </button>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                        <tr>
                            <th class="px-4 py-3 text-left">Organisasi / Layanan</th>
                            <th class="px-4 py-3 text-left">Peran FHIR &amp; Lokasi</th>
                            <th class="px-4 py-3 text-left">Periode &amp; Jadwal</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($practitioner->practitionerRoles as $role)
                            @php
                                $roleEditPayload = [
                                    'organization_id' => $role->organization_id ?? '',
                                    'healthcare_service_id' => $role->healthcare_service_id ?? '',
                                    'role_code' => $role->role_code?->value ?? 'doctor',
                                    'location_id' => $role->location_id ?? '',
                                    'specialty_code' => $role->specialty_code ?? '',
                                    'specialty_display' => $role->specialty_display ?? '',
                                    'effective_from' => $role->effective_from?->format('Y-m-d') ?? '',
                                    'effective_to' => $role->effective_to?->format('Y-m-d') ?? '',
                                    'phone' => $role->phone ?? '',
                                    'email' => $role->email ?? '',
                                    'notes' => $role->notes ?? '',
                                    'is_primary' => (bool) $role->is_primary,
                                    'is_active' => (bool) $role->is_active,
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-slate-900 dark:text-slate-100">
                                            {{ $role->healthcareService?->name ?? $role->organization?->name ?? 'Unit' }}
                                        </span>
                                        @if ($role->is_primary)
                                            <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-semibold text-sky-700 dark:bg-sky-950 dark:text-sky-300">
                                                Utama
                                            </span>
                                        @endif
                                    </div>
                                    <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                        Organisasi: {{ $role->organization?->name ?? '—' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs">
                                    <div class="font-medium text-slate-800 dark:text-slate-200">{{ $role->role_code?->label() ?? 'Dokter' }}</div>
                                    <div class="text-slate-500 dark:text-slate-400">
                                        Lokasi: {{ $role->location?->name ?? '—' }}
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs tabular-nums text-slate-600 dark:text-slate-400">
                                    <div>
                                        {{ $role->effective_from?->format('d/m/Y') ?? 'Sejak awal' }} — {{ $role->effective_to?->format('d/m/Y') ?? 'Seterusnya' }}
                                    </div>
                                    <div class="mt-0.5">
                                        Jadwal aktif: <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $role->active_schedules_count }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($role->is_active)
                                        <span class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">Aktif</span>
                                    @else
                                        <span class="inline-flex rounded-full border border-slate-200 bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @if ($role->is_active && ! $role->is_primary)
                                            <form method="POST" action="{{ route('admin.master.practitioners.roles.primary', [$practitioner, $role]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="rounded border border-sky-300 px-2 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-sky-800 dark:text-sky-300">
                                                    Jadikan Utama
                                                </button>
                                            </form>
                                        @endif
                                        <button
                                            type="button"
                                            @click="openEditRole({{ Illuminate\Support\Js::from($roleEditPayload) }}, '{{ route('admin.master.practitioners.roles.update', [$practitioner, $role]) }}')"
                                            class="rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.master.practitioners.roles.toggle', [$practitioner, $role]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="rounded border border-amber-300 px-2 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-800 dark:text-amber-300">
                                                {{ $role->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        @if ((int) $role->schedules_count === 0)
                                            <form method="POST" action="{{ route('admin.master.practitioners.roles.destroy', [$practitioner, $role]) }}" onsubmit="return confirm('Lepaskan penugasan ini secara permanen?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded border border-rose-300 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300">
                                                    Lepas
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                    Praktisi belum memiliki penugasan unit atau layanan.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- TAB 3: Jadwal Praktik Terkait --}}
    <div x-show="tab === 'schedules'" x-cloak class="space-y-4">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Jadwal Praktik Terkait (Read-Only)</h2>
            <a href="{{ route('admin.master.schedules.index') }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">
                Kelola Jadwal &amp; Slot &rarr;
            </a>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 text-left">Hari &amp; Jam</th>
                        <th class="px-4 py-3 text-left">Unit / Layanan</th>
                        <th class="px-4 py-3 text-left">Lokasi</th>
                        <th class="px-4 py-3 text-left">Kuota</th>
                        <th class="px-4 py-3 text-left">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($schedules as $schedule)
                        <tr>
                            <td class="px-4 py-3 font-medium tabular-nums text-slate-900 dark:text-slate-100">
                                {{ $dayNames[$schedule->day_of_week] ?? $schedule->day_of_week }}, {{ substr((string) $schedule->start_time, 0, 5) }}–{{ substr((string) $schedule->end_time, 0, 5) }}
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                {{ $schedule->practitionerRole?->healthcareService?->name ?? $schedule->practitionerRole?->organization?->name ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{{ $schedule->location?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs tabular-nums text-slate-700 dark:text-slate-300">{{ $schedule->quota }} pasien</td>
                            <td class="px-4 py-3 text-xs">
                                <span class="inline-flex rounded-full px-2 py-0.5 font-medium {{ $schedule->is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400' }}">
                                    {{ $schedule->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
                                Belum ada jadwal praktik terdaftar untuk praktisi ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- TAB 4: Integrasi & FHIR R4 JSON --}}
    <div x-show="tab === 'fhir'" x-cloak class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">HL7 FHIR R4 Practitioner JSON (NIK Masked)</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Endpoint standar <code class="font-mono">application/fhir+json</code> untuk preview &amp; integrasi SATUSEHAT.</p>
                </div>
                <a
                    href="{{ route('admin.master.practitioners.fhir', $practitioner) }}"
                    target="_blank"
                    class="rounded-lg border border-sky-300 bg-sky-50 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-sky-800 dark:bg-sky-950/50 dark:text-sky-300"
                >
                    Buka Endpoint FHIR Practitioner &nearr;
                </a>
            </div>
            <pre class="mt-4 max-h-96 overflow-auto rounded-lg bg-slate-950 p-4 text-xs text-emerald-300">{{ $fhirPractitionerJson }}</pre>
        </div>

        @if ($practitioner->practitionerRoles->isNotEmpty())
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Endpoint FHIR PractitionerRole per Penugasan</h3>
                <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($practitioner->practitionerRoles as $role)
                        <div class="flex items-center justify-between py-2.5 text-xs">
                            <div>
                                <span class="font-medium text-slate-900 dark:text-slate-100">{{ $role->healthcareService?->name ?? $role->organization?->name ?? 'Unit' }}</span>
                                <span class="text-slate-500 dark:text-slate-400"> • {{ $role->role_code?->label() }}</span>
                            </div>
                            <a
                                href="{{ route('admin.master.practitioners.roles.fhir', [$practitioner, $role]) }}"
                                target="_blank"
                                class="font-medium text-sky-600 hover:underline dark:text-sky-400"
                            >
                                Lihat FHIR JSON &nearr;
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- Slide-Over Drawer: Tambah / Edit Penugasan (PractitionerRole) --}}
    <div
        x-show="roleDrawerOpen"
        x-cloak
        class="fixed inset-0 z-50 flex justify-end bg-slate-950/50 backdrop-blur-xs"
        @keydown.escape.window="roleDrawerOpen = false"
    >
        <div
            @click.outside="roleDrawerOpen = false"
            class="flex h-full w-full max-w-xl flex-col bg-white shadow-2xl dark:bg-slate-900"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100" x-text="roleIsEdit ? 'Edit Penugasan Unit' : 'Tambah Penugasan Unit'"></h2>
                <button type="button" @click="roleDrawerOpen = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <form method="POST" :action="roleFormAction" class="flex-1 overflow-y-auto p-6 space-y-4">
                @csrf
                <template x-if="roleIsEdit">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi / Unit</label>
                    <select name="organization_id" x-model="roleForm.organization_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        <option value="">-- Otomatis dari Layanan / Pilih Organisasi --</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">[{{ $org->code }}] {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Layanan Kesehatan / Poliklinik</label>
                    <select name="healthcare_service_id" x-model="roleForm.healthcare_service_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                        <option value="">-- Opsional / Seluruh Unit --</option>
                        @foreach ($healthcareServices as $svc)
                            <option value="{{ $svc->id }}">[{{ $svc->code }}] {{ $svc->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Peran FHIR *</label>
                        <select name="role_code" x-model="roleForm.role_code" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            @foreach ($roleCodes as $rc)
                                <option value="{{ $rc->value }}">{{ $rc->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Lokasi Praktik Default (Non-Bed)</label>
                        <select name="location_id" x-model="roleForm.location_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            <option value="">-- Opsional --</option>
                            @foreach ($assignableLocations as $loc)
                                <option value="{{ $loc->id }}">[{{ $loc->code }}] {{ $loc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Efektif Mulai</label>
                        <input type="date" name="effective_from" x-model="roleForm.effective_from" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Efektif Sampai</label>
                        <input type="date" name="effective_to" x-model="roleForm.effective_to" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Catatan Penugasan</label>
                    <textarea name="notes" rows="2" x-model="roleForm.notes" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"></textarea>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="is_primary" value="1" x-model="roleForm.is_primary" class="rounded border-slate-300 text-sky-600">
                        Jadikan Penugasan Utama
                    </label>
                    <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                        <input type="checkbox" name="is_active" value="1" x-model="roleForm.is_active" class="rounded border-slate-300 text-sky-600">
                        Status Aktif
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" @click="roleDrawerOpen = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">
                        Batal
                    </button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">
                        Simpan Penugasan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
