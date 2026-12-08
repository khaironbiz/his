@extends('layouts.app')

@section('title', 'Praktisi & Tenaga Medis HL7 FHIR')
@section('page_title', 'Master & IAM — Praktisi & Tenaga Medis (HL7 FHIR R4 Practitioner)')

@section('content')
<div
    x-data="{
        drawerOpen: {{ $errors->any() ? 'true' : 'false' }},
        strIsLifetime: {{ old('str_is_lifetime') ? 'true' : 'false' }}
    }"
    class="w-full space-y-6"
>
    {{-- Header & Primary Action --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                Manajemen Praktisi &amp; Penugasan Unit
            </h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                Kelola profil tenaga kesehatan (PPA), kredensial STR/SIP, kode IHS SATUSEHAT &amp; DPJP BPJS, tautan akun IAM, serta penugasan unit layanan.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a
                href="{{ route('admin.master.professions.index') }}"
                class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-xs transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
            >
                Master Profesi
            </a>
            <button
                type="button"
                @click="drawerOpen = true"
                class="inline-flex items-center gap-2 rounded-lg bg-sky-600 px-4 py-2 text-sm font-medium text-white shadow-xs transition hover:bg-sky-700 focus:outline-none focus:ring-2 focus:ring-sky-500/40"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Tambah Praktisi
            </button>
        </div>
    </div>

    {{-- Flash Status & Validation Errors --}}
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200">
            <p class="font-semibold">Terdapat kesalahan validasi:</p>
            <ul class="mt-1 list-disc pl-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 4 KPI Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <a
            href="{{ route('admin.master.practitioners.index', ['status' => 'active']) }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-sky-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-sky-700"
        >
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">Praktisi Aktif</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                    </svg>
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $kpi['active_count'] }}</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tenaga kesehatan terdaftar &amp; aktif</p>
        </a>

        <a
            href="{{ route('admin.master.practitioners.index', ['credential' => 'alert']) }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-rose-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-rose-700"
        >
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">STR/SIP Kritis</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold tabular-nums {{ $kpi['credential_alert_count'] > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-slate-100' }}">
                {{ $kpi['credential_alert_count'] }}
            </p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Kedaluwarsa atau berakhir ≤ 90 hari</p>
        </a>

        <a
            href="{{ route('admin.master.practitioners.index', ['iam_link' => 'unlinked']) }}"
            class="group rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-amber-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-amber-700"
        >
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">Belum Tertaut IAM</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
                    </svg>
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $kpi['unlinked_iam_count'] }}</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Praktisi aktif tanpa akun login sistem</p>
        </a>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">Belum Ada Unit</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21" />
                    </svg>
                </span>
            </div>
            <p class="mt-2 text-2xl font-bold tabular-nums text-slate-900 dark:text-slate-100">{{ $kpi['unassigned_role_count'] }}</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Praktisi aktif tanpa PractitionerRole</p>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form
        method="GET"
        action="{{ route('admin.master.practitioners.index') }}"
        class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900"
    >
        <div class="grid grid-cols-1 gap-3 md:grid-cols-6">
            <div class="md:col-span-2">
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Cari Praktisi</label>
                <input
                    type="text"
                    name="q"
                    value="{{ $filters['q'] }}"
                    placeholder="Nama, STR, SIP, IHS, Kode BPJS, username..."
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Profesi</label>
                <select
                    name="profession_id"
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
                    <option value="">Semua Profesi</option>
                    @foreach ($professions as $prof)
                        <option value="{{ $prof->id }}" @selected($filters['profession_id'] === $prof->id)>{{ $prof->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Kredensial STR/SIP</label>
                <select
                    name="credential"
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
                    <option value="">Semua Kredensial</option>
                    <option value="alert" @selected($filters['credential'] === 'alert')>Kritis (Expired / ≤90 Hari)</option>
                    @foreach ($credentialStatuses as $cs)
                        <option value="{{ $cs->value }}" @selected($filters['credential'] === $cs->value)>{{ $cs->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Status / IAM</label>
                <div class="mt-1 grid grid-cols-2 gap-1.5">
                    <select
                        name="status"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                    >
                        <option value="">Semua</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    </select>
                    <select
                        name="iam_link"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                    >
                        <option value="">IAM</option>
                        <option value="linked" @selected($filters['iam_link'] === 'linked')>Tertaut</option>
                        <option value="unlinked" @selected($filters['iam_link'] === 'unlinked')>Belum</option>
                    </select>
                </div>
            </div>
            <div class="flex items-end gap-2">
                <button
                    type="submit"
                    class="flex-1 rounded-lg bg-slate-900 px-3 py-2 text-sm font-medium text-white transition hover:bg-slate-800 dark:bg-sky-600 dark:hover:bg-sky-700"
                >
                    Filter
                </button>
                <a
                    href="{{ route('admin.master.practitioners.index') }}"
                    class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                >
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- Practitioners Table --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3 text-left">Praktisi &amp; Profesi</th>
                        <th class="px-4 py-3 text-left">Kredensial (STR / SIP)</th>
                        <th class="px-4 py-3 text-left">SATUSEHAT / BPJS</th>
                        <th class="px-4 py-3 text-left">Akun IAM</th>
                        <th class="px-4 py-3 text-left">Penugasan Unit</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($practitioners as $practitioner)
                        @php
                            $credStatus = $practitioner->credentialStatus();
                            $primaryRole = $practitioner->primaryRole;
                            $extraRoles = max(0, (int) $practitioner->active_roles_count - ($primaryRole ? 1 : 0));
                        @endphp
                        <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-slate-100">
                                    {{ $practitioner->formattedName() }}
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                                    <span class="rounded bg-sky-50 px-1.5 py-0.5 font-medium text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">
                                        {{ $practitioner->profession?->name ?? '-' }}
                                    </span>
                                    @if ($practitioner->specialty)
                                        <span>• {{ $practitioner->specialty }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $credStatus->badgeClasses() }}">
                                    {{ $credStatus->label() }}
                                </span>
                                <div class="mt-1 space-y-0.5 text-xs tabular-nums text-slate-600 dark:text-slate-400">
                                    <div>STR: {{ $practitioner->str_number ?: '—' }} @if($practitioner->str_is_lifetime)<span class="text-emerald-600 dark:text-emerald-400">(Seumur Hidup)</span>@endif</div>
                                    <div>SIP: {{ $practitioner->sip_number ?: '—' }} @if($practitioner->sip_valid_until)<span>(s.d. {{ $practitioner->sip_valid_until->format('d/m/Y') }})</span>@endif</div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs tabular-nums text-slate-600 dark:text-slate-300">
                                <div>IHS: <span class="font-medium">{{ $practitioner->ihs_practitioner_id ?: '—' }}</span></div>
                                <div>BPJS: <span class="font-medium">{{ $practitioner->bpjs_dpjp_code ?: '—' }}</span></div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($practitioner->user)
                                    <div class="font-medium text-slate-900 dark:text-slate-100">{{ $practitioner->user->name }}</div>
                                    <div class="text-slate-500 dark:text-slate-400">{{ '@' . $practitioner->user->username }}</div>
                                @else
                                    <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                                        Belum Tertaut
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($primaryRole)
                                    <div class="font-medium text-slate-900 dark:text-slate-100">
                                        {{ $primaryRole->healthcareService?->name ?? $primaryRole->organization?->name ?? 'Unit' }}
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
                                        <span>{{ $primaryRole->organization?->name ?? '-' }}</span>
                                        @if ($extraRoles > 0)
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                +{{ $extraRoles }} unit
                                            </span>
                                        @endif
                                    </div>
                                @elseif ((int) $practitioner->active_roles_count > 0)
                                    <span class="font-medium text-slate-700 dark:text-slate-300">{{ $practitioner->active_roles_count }} penugasan aktif</span>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500">Belum ditugaskan</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($practitioner->is_active)
                                    <span class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
                                        Aktif
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400">
                                        Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a
                                    href="{{ route('admin.master.practitioners.show', $practitioner) }}"
                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:border-sky-400 hover:text-sky-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:border-sky-600 dark:hover:text-sky-300"
                                >
                                    Kelola
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                                Belum ada data praktisi yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Slide-Over Drawer: Tambah Praktisi --}}
    <div
        x-show="drawerOpen"
        x-cloak
        class="fixed inset-0 z-50 flex justify-end bg-slate-950/50 backdrop-blur-xs"
        @keydown.escape.window="drawerOpen = false"
    >
        <div
            @click.outside="drawerOpen = false"
            class="flex h-full w-full max-w-2xl flex-col bg-white shadow-2xl dark:bg-slate-900"
        >
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                <div>
                    <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Tambah Praktisi / Tenaga Kesehatan</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Data ini membentuk resource HL7 FHIR R4 Practitioner.</p>
                </div>
                <button
                    type="button"
                    @click="drawerOpen = false"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800"
                >
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form
                method="POST"
                action="{{ route('admin.master.practitioners.store') }}"
                class="flex-1 overflow-y-auto p-6 space-y-5"
            >
                @csrf

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Gelar Depan</label>
                        <input type="text" name="prefix_title" value="{{ old('prefix_title') }}" placeholder="dr. / Ns." class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lengkap <span class="text-rose-500">*</span></label>
                        <input type="text" name="full_name" required value="{{ old('full_name') }}" placeholder="Budi Santoso" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Gelar Belakang</label>
                        <input type="text" name="suffix_title" value="{{ old('suffix_title') }}" placeholder="Sp.PD" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Profesi (PPA) <span class="text-rose-500">*</span></label>
                        <select name="profession_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            <option value="">-- Pilih Profesi --</option>
                            @foreach ($professions as $prof)
                                <option value="{{ $prof->id }}" @selected(old('profession_id') === $prof->id)>{{ $prof->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Kepegawaian</label>
                        <select name="employment_type" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                            @foreach ($employmentTypes as $et)
                                <option value="{{ $et->value }}" @selected(old('employment_type', 'permanent') === $et->value)>{{ $et->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Spesialisasi</label>
                        <input type="text" name="specialty" value="{{ old('specialty') }}" placeholder="Penyakit Dalam / Anak" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">NIK (16 Digit — Terenkripsi)</label>
                        <input type="text" name="nik" maxlength="16" value="{{ old('nik') }}" placeholder="3201xxxxxxxxxxxx" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3 dark:border-slate-800 dark:bg-slate-800/40">
                    <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">Kredensial STR &amp; SIP</h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nomor STR</label>
                            <input type="text" name="str_number" value="{{ old('str_number') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        <div class="flex items-end pb-2">
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                                <input type="checkbox" name="str_is_lifetime" value="1" x-model="strIsLifetime" class="rounded border-slate-300 text-sky-600">
                                STR Seumur Hidup (UU 17/2023)
                            </label>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku STR s.d.</label>
                            <input type="date" name="str_valid_until" value="{{ old('str_valid_until') }}" :disabled="strIsLifetime" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nomor SIP</label>
                            <input type="text" name="sip_number" value="{{ old('sip_number') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku SIP s.d.</label>
                            <input type="date" name="sip_valid_until" value="{{ old('sip_valid_until') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tautkan Akun IAM (Opsional)</label>
                            <select name="user_id" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                                <option value="">-- Belum Ditautkan --</option>
                                @foreach ($linkableUsers as $u)
                                    <option value="{{ $u->id }}" @selected(old('user_id') === $u->id)>{{ $u->name }} ({{ '@' . $u->username }})</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">IHS Practitioner ID (SATUSEHAT)</label>
                        <input type="text" name="ihs_practitioner_id" value="{{ old('ihs_practitioner_id') }}" placeholder="N10000001" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode DPJP BPJS (VClaim/HFIS)</label>
                        <input type="text" name="bpjs_dpjp_code" value="{{ old('bpjs_dpjp_code') }}" placeholder="12345" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm tabular-nums dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button type="button" @click="drawerOpen = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                        Batal
                    </button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">
                        Simpan Praktisi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
