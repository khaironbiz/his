@extends('layouts.app')

@section('title', 'Manajemen Bed (Admisi)')
@section('page_title', 'Admisi — Manajemen Bed & Okupasi Ruangan')

@section('content')
@php
    $assignUrlTemplate = route('admission.clinical.beds.assign', ['bed' => '__BED_ID__']);
@endphp

<div
    x-data="{
        assignModalOpen: false,
        assignAction: '',
        targetBed: null,
        candidateSearch: '',
        selectedEncounterId: '',
        dpjpId: '',
        sepNumber: '',
        reason: '',
        candidates: @js($candidateEncounters),
        assignUrlTemplate: @js($assignUrlTemplate),
        openAssignModal(bed) {
            this.targetBed = bed;
            this.assignAction = this.assignUrlTemplate.replace('__BED_ID__', bed.id);
            this.candidateSearch = '';
            this.selectedEncounterId = '';
            this.dpjpId = '';
            this.sepNumber = '';
            this.reason = '';
            this.assignModalOpen = true;
        },
        closeAssignModal() {
            this.assignModalOpen = false;
        },
        selectCandidate(candidate) {
            this.selectedEncounterId = candidate.id;
            this.dpjpId = candidate.dpjp_id || '';
            this.sepNumber = candidate.sep_number || '';
        },
        get filteredCandidates() {
            const q = this.candidateSearch.trim().toLowerCase();
            const requiredClass = this.targetBed ? this.targetBed.ward_encounter_class : null;
            return this.candidates.filter((c) => {
                if (requiredClass && c.class !== requiredClass) {
                    return false;
                }
                if (q && !(c.search_blob || '').includes(q)) {
                    return false;
                }
                return true;
            });
        },
        get selectedCandidate() {
            return this.candidates.find((c) => c.id === this.selectedEncounterId) || null;
        },
        get hasGenderMismatch() {
            if (!this.targetBed || !this.selectedCandidate) {
                return false;
            }
            const g = this.selectedCandidate.patient_gender;
            if (g !== 'male' && g !== 'female') {
                return false;
            }
            const roomGenders = this.targetBed.room_genders || [];
            return roomGenders.length > 0 && roomGenders.some((rg) => rg !== g);
        }
    }"
    @keydown.escape.window="if (assignModalOpen) closeAssignModal()"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
            <p class="font-semibold">Gagal memproses penempatan bed:</p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5 text-xs">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- KPI Okupasi Bed --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Bed</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['total'] }}</p>
        </div>
        <div class="rounded-2xl border border-emerald-200/80 bg-white p-4 shadow-sm dark:border-emerald-500/20 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Tersedia (U)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['available'] }}</p>
        </div>
        <div class="rounded-2xl border border-sky-200/80 bg-white p-4 shadow-sm dark:border-cyan-500/20 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-sky-700 dark:text-cyan-300">Terisi (O)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['occupied'] }}</p>
        </div>
        <div class="rounded-2xl border border-amber-200/80 bg-white p-4 shadow-sm dark:border-amber-500/20 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-amber-700 dark:text-amber-300">Pembersihan (H)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-amber-600 dark:text-amber-400">{{ $stats['housekeeping'] }}</p>
        </div>
        <div class="rounded-2xl border border-rose-200/80 bg-white p-4 shadow-sm dark:border-rose-500/20 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-rose-700 dark:text-rose-300">Tutup / Isolasi</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-rose-600 dark:text-rose-400">{{ $stats['unavailable'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">BOR Aktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ number_format($stats['bor_percent'], 1) }}%</p>
        </div>
    </div>

    {{-- Filter Bar --}}
    <x-ui.card title="Papan Okupasi Ruangan &amp; Bed" subtitle="Filter berdasarkan bangsal (ward), status bed, atau kelas kamar. Klik bed Tersedia (U) untuk menempatkan pasien yang telah di-encounter.">
        <x-slot:actions>
            <a
                href="{{ route('admission.clinical.encounters.index') }}"
                class="inline-flex min-h-[40px] items-center rounded-xl border border-slate-300 bg-white px-3.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                Daftar Kunjungan
            </a>
        </x-slot:actions>

        <form method="GET" action="{{ route('admission.clinical.beds.index') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
            <div class="md:col-span-2">
                <label for="filter-encounter-class" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    Jenis Encounter Ward
                </label>
                <select
                    id="filter-encounter-class"
                    name="encounter_class"
                    onchange="this.form.submit()"
                    class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs font-medium text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                    <option value="">Semua Jenis</option>
                    @foreach ($wardEncounterClasses as $wec)
                        <option value="{{ $wec->value }}" @selected($encounterClassFilter === $wec->value)>
                            {{ $wec->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-3">
                <label for="filter-ward" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    Ward / Bangsal
                </label>
                <select
                    id="filter-ward"
                    name="ward_id"
                    onchange="this.form.submit()"
                    class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs font-medium text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                    <option value="">Semua Ward ({{ $allWards->count() }})</option>
                    @foreach ($allWards as $wardOption)
                        <option value="{{ $wardOption->id }}" @selected($wardFilter === $wardOption->id)>
                            {{ $wardOption->name }} ({{ $wardOption->code }})@if ($wardOption->encounter_class) — [{{ $wardOption->encounter_class->value }}]@endif
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="filter-status" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    Status Bed
                </label>
                <select
                    id="filter-status"
                    name="status"
                    class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                    <option value="">Semua Status</option>
                    <option value="U" @selected($statusFilter === 'U')>Tersedia (U)</option>
                    <option value="O" @selected($statusFilter === 'O')>Terisi (O)</option>
                    <option value="H" @selected($statusFilter === 'H')>Pembersihan (H)</option>
                    <option value="unavailable" @selected($statusFilter === 'unavailable')>Tutup / Isolasi (C/K/I)</option>
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="filter-class" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    Kelas Kamar
                </label>
                <select
                    id="filter-class"
                    name="care_class"
                    class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                    <option value="">Semua Kelas</option>
                    @foreach ($careClasses as $careClass)
                        <option value="{{ $careClass->value }}" @selected($careClassFilter === $careClass->value)>
                            {{ $careClass->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <label for="filter-search" class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    Cari Kamar / Bed / Pasien
                </label>
                <input
                    id="filter-search"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Kode, nama, MRN..."
                    class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
            </div>

            <div class="flex items-end gap-2 md:col-span-1">
                <x-ui.button type="submit" variant="primary" class="min-h-[40px] flex-1 px-2 text-xs">Cari</x-ui.button>
                @if ($wardFilter !== '' || $encounterClassFilter !== '' || $statusFilter !== '' || $careClassFilter !== '' || $search !== '')
                    <a
                        href="{{ route('admission.clinical.beds.index') }}"
                        class="inline-flex min-h-[40px] items-center justify-center rounded-xl border border-slate-300 px-2.5 text-xs font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </x-ui.card>

    {{-- Daftar Ward -> Ruangan -> Bed --}}
    @forelse ($wards as $ward)
        <section class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3 dark:border-slate-800 dark:bg-slate-900/50">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $ward['name'] }}</h2>
                        <span class="rounded-md bg-slate-200/80 px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $ward['code'] }}</span>
                        @if ($ward['encounter_class'])
                            <x-ui.badge :variant="$ward['encounter_class']->badgeVariant()">{{ $ward['encounter_class']->label() }}</x-ui.badge>
                        @endif
                    </div>
                    @if ($ward['breadcrumb'] !== '' || $ward['organization_name'])
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ implode(' · ', array_filter([$ward['breadcrumb'], $ward['organization_name']])) }}
                        </p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2 font-mono text-xs tabular-nums">
                    @if ($ward['is_full'])
                        <span class="rounded-lg border border-rose-300 bg-rose-100 px-2.5 py-1 font-bold uppercase text-rose-700 dark:border-rose-500/40 dark:bg-rose-500/20 dark:text-rose-300">
                            FULL
                        </span>
                    @endif
                    <span class="rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 font-semibold text-sky-700 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300">
                        {{ $ward['occupied_beds'] }} / {{ $ward['total_beds'] }} Terisi
                    </span>
                    <span class="rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                        {{ $ward['available_beds'] }} Tersedia
                    </span>
                </div>
            </div>

            @if ($ward['rooms'] === [])
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-400">
                    Belum ada ruangan atau bed aktif yang cocok dengan filter pada bangsal ini.
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                    @foreach ($ward['rooms'] as $room)
                        @php
                            $tariff = $room['tariff'];
                            $tariffLabel = $tariff
                                ? $tariff->careClass->label().' — Rp '.number_format($tariff->amount, 0, ',', '.').'/malam'
                                : 'Tarif kamar belum ditetapkan';
                            $genderBadges = array_map(
                                static fn (string $g): string => $g === 'male' ? 'Laki-laki' : 'Perempuan',
                                $room['occupant_genders'],
                            );
                        @endphp
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
                            <div class="mb-3 flex flex-wrap items-start justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">{{ $room['name'] }}</h3>
                                        <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $room['code'] }}</span>
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        @if ($tariff)
                                            <span class="inline-flex items-center rounded-md bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300">
                                                {{ $tariff->careClass->label() }}
                                            </span>
                                            <span class="font-mono text-[11px] font-medium tabular-nums text-slate-600 dark:text-slate-300">
                                                Rp {{ number_format($tariff->amount, 0, ',', '.') }}/malam
                                            </span>
                                        @else
                                            <span class="text-[11px] italic text-slate-400 dark:text-slate-500">Tanpa tarif kamar</span>
                                        @endif

                                        @if ($genderBadges !== [])
                                            <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                Penghuni: {{ implode(' & ', $genderBadges) }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    @if ($room['is_full'])
                                        <span class="rounded-md bg-rose-100 px-2 py-0.5 font-mono text-[10px] font-bold uppercase text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">
                                            FULL
                                        </span>
                                    @endif
                                    <span class="font-mono text-xs font-semibold tabular-nums text-slate-500 dark:text-slate-400">
                                        {{ $room['occupied_beds'] }}/{{ $room['total_beds'] }} bed
                                    </span>
                                </div>
                            </div>

                            @if ($room['beds'] === [])
                                <p class="py-3 text-center text-xs text-slate-400 dark:text-slate-500">Belum ada bed terdaftar di ruangan ini.</p>
                            @else
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    @foreach ($room['beds'] as $bed)
                                        @php
                                            /** @var \App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus $op */
                                            $op = $bed['operational_status'];
                                            $occupant = $bed['occupant'];
                                            $cardBorder = match ($op->value) {
                                                'U' => 'border-emerald-200 bg-emerald-50/30 dark:border-emerald-500/30 dark:bg-emerald-500/5',
                                                'O' => 'border-sky-200 bg-sky-50/30 dark:border-cyan-500/30 dark:bg-cyan-500/5',
                                                'H' => 'border-amber-200 bg-amber-50/30 dark:border-amber-500/30 dark:bg-amber-500/5',
                                                default => 'border-rose-200 bg-rose-50/30 dark:border-rose-500/30 dark:bg-rose-500/5',
                                            };
                                            $bedModalPayload = [
                                                'id' => $bed['id'],
                                                'code' => $bed['code'],
                                                'name' => $bed['name'],
                                                'room_name' => $room['name'],
                                                'ward_name' => $ward['name'],
                                                'ward_encounter_class' => $ward['encounter_class_value'],
                                                'ward_encounter_class_label' => $ward['encounter_class_label'],
                                                'tariff_label' => $tariffLabel,
                                                'room_genders' => $room['occupant_genders'],
                                            ];
                                        @endphp

                                        <div class="flex flex-col justify-between rounded-xl border p-3 transition {{ $cardBorder }}">
                                            <div>
                                                <div class="flex items-start justify-between gap-2">
                                                    <div class="min-w-0">
                                                        <p class="truncate text-sm font-semibold text-slate-900 dark:text-white">{{ $bed['name'] }}</p>
                                                        <p class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $bed['code'] }}</p>
                                                    </div>
                                                    <x-ui.badge :variant="$op->badgeVariant()">{{ $op->value }}</x-ui.badge>
                                                </div>

                                                @if ($occupant)
                                                    <div class="mt-2.5 space-y-1 border-t border-slate-200/70 pt-2 text-xs dark:border-slate-700/70">
                                                        <p class="truncate font-semibold text-slate-900 dark:text-white">
                                                            {{ $occupant['patient_name'] }}
                                                        </p>
                                                        <p class="font-mono text-[11px] tabular-nums text-slate-600 dark:text-slate-300">
                                                            {{ $occupant['patient_mrn'] }}
                                                            · {{ $occupant['patient_gender'] === 'male' ? 'L' : ($occupant['patient_gender'] === 'female' ? 'P' : '-') }}
                                                            @if ($occupant['patient_age'])
                                                                / {{ $occupant['patient_age'] }}
                                                            @endif
                                                        </p>
                                                        <p class="truncate font-mono text-[11px] tabular-nums text-sky-700 dark:text-cyan-300">
                                                            {{ $occupant['encounter_number'] }}
                                                        </p>
                                                        <p class="truncate text-[11px] text-slate-500 dark:text-slate-400">
                                                            DPJP: {{ $occupant['dpjp_name'] }}
                                                        </p>
                                                        @if ($occupant['los_days'])
                                                            <p class="font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">
                                                                Lama Rawat: {{ $occupant['los_days'] }} hari
                                                            </p>
                                                        @endif
                                                    </div>
                                                @else
                                                    <p class="mt-2.5 text-xs text-slate-500 dark:text-slate-400">
                                                        {{ $op->labelId() }}
                                                    </p>
                                                @endif
                                            </div>

                                            <div class="mt-3 pt-2">
                                                @if ($bed['can_assign'])
                                                    <button
                                                        type="button"
                                                        @click='openAssignModal(@json($bedModalPayload))'
                                                        class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
                                                    >
                                                        + Masukkan Pasien
                                                    </button>
                                                @elseif ($occupant)
                                                    <a
                                                        href="{{ route('admission.clinical.encounters.show', $occupant['encounter_id']) }}"
                                                        class="inline-flex w-full items-center justify-center rounded-lg border border-sky-300 bg-white px-3 py-1.5 text-xs font-semibold text-sky-700 transition hover:bg-sky-50 dark:border-cyan-500/40 dark:bg-slate-900 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                                    >
                                                        Detail Kunjungan
                                                    </a>
                                                @elseif ($bed['can_mark_ready'])
                                                    <form method="POST" action="{{ route('admission.clinical.beds.mark-ready', $bed['id']) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        @if ($wardFilter !== '')
                                                            <input type="hidden" name="ward_id" value="{{ $wardFilter }}">
                                                        @endif
                                                        <button
                                                            type="submit"
                                                            class="inline-flex w-full items-center justify-center rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-800 transition hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25"
                                                        >
                                                            Tandai Siap Pakai (U)
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="block w-full rounded-lg border border-slate-200 bg-slate-100/80 px-3 py-1.5 text-center text-[11px] font-medium text-slate-500 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-400">
                                                        Tidak Dapat Ditempati
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @empty
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900/50">
            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">Tidak ada bangsal (Ward) atau bed yang ditemukan.</p>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                Pastikan Admin RS telah menambahkan hierarki lokasi bertipe Ward (`wa`) → Room (`ro`) → Bed (`bd`) yang aktif, atau ubah filter pencarian Anda.
            </p>
        </div>
    @endforelse

    {{-- Slide-Over Modal: Masukkan Pasien ke Bed Kosong --}}
    <div
        x-show="assignModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex justify-end bg-slate-950/60 backdrop-blur-xs"
    >
        <div class="fixed inset-0" @click="closeAssignModal()"></div>

        <div class="relative z-10 flex h-full w-full max-w-xl flex-col bg-white shadow-2xl dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Penempatan Pasien ke Bed</p>
                    <h3 class="mt-0.5 text-base font-bold text-slate-900 dark:text-white" x-text="targetBed ? `${targetBed.name} (${targetBed.code})` : ''"></h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400" x-text="targetBed ? `${targetBed.ward_name} → ${targetBed.room_name}` : ''"></p>
                    <p
                        x-show="targetBed && targetBed.ward_encounter_class_label"
                        class="mt-1 inline-flex items-center rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300"
                        x-text="targetBed ? `Khusus Pasien: ${targetBed.ward_encounter_class_label} (${targetBed.ward_encounter_class})` : ''"
                    ></p>
                    <p class="mt-1 font-mono text-xs font-medium tabular-nums text-sky-700 dark:text-cyan-300" x-text="targetBed ? targetBed.tariff_label : ''"></p>
                </div>
                <button
                    type="button"
                    @click="closeAssignModal()"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    aria-label="Tutup"
                >
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" :action="assignAction" class="flex flex-1 flex-col overflow-hidden">
                @csrf
                @if ($wardFilter !== '')
                    <input type="hidden" name="ward_id" value="{{ $wardFilter }}">
                @endif
                <input type="hidden" name="encounter_id" :value="selectedEncounterId">

                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    {{-- Pencarian Pasien / Encounter --}}
                    <div>
                        <label for="candidate-search" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-200">
                            Pilih Pasien yang Sudah Di-Encounter
                        </label>
                        <input
                            id="candidate-search"
                            type="search"
                            x-model="candidateSearch"
                            placeholder="Ketik nama pasien, MRN, nomor encounter, atau DPJP..."
                            class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>

                    {{-- Daftar Kandidat Encounter --}}
                    <div class="max-h-64 space-y-2 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50/60 p-2 dark:border-slate-800 dark:bg-slate-950/40">
                        <template x-if="filteredCandidates.length === 0">
                            <div class="p-4 text-center text-xs text-slate-500 dark:text-slate-400">
                                Tidak ada kunjungan aktif yang cocok. Daftarkan kunjungan pasien terlebih dahulu di menu <strong>Manajemen Kunjungan</strong>.
                            </div>
                        </template>

                        <template x-for="cand in filteredCandidates" :key="cand.id">
                            <button
                                type="button"
                                @click="selectCandidate(cand)"
                                :class="selectedEncounterId === cand.id
                                    ? 'border-sky-500 bg-sky-50/80 ring-2 ring-sky-500/20 dark:border-cyan-400 dark:bg-cyan-500/10'
                                    : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-700'"
                                class="w-full rounded-xl border p-3 text-left transition"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-bold text-slate-900 dark:text-white" x-text="cand.patient_name"></p>
                                        <p class="mt-0.5 font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">
                                            <span x-text="cand.patient_mrn"></span>
                                            · <span x-text="cand.patient_gender === 'male' ? 'Laki-laki' : (cand.patient_gender === 'female' ? 'Perempuan' : '-')"></span>
                                            <span x-show="cand.patient_age" x-text="` / ${cand.patient_age}`"></span>
                                        </p>
                                    </div>
                                    <span
                                        class="shrink-0 rounded-md px-2 py-0.5 font-mono text-[10px] font-bold uppercase"
                                        :class="{
                                            'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200': cand.class === 'IGD',
                                            'bg-sky-100 text-sky-800 dark:bg-cyan-500/20 dark:text-cyan-200': cand.class === 'RJ' || cand.class === 'PENUNJANG',
                                            'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-200': cand.class === 'RI',
                                        }"
                                        x-text="cand.class_label"
                                    ></span>
                                </div>
                                <div class="mt-1.5 flex flex-wrap items-center justify-between gap-1 text-[11px] text-slate-600 dark:text-slate-300">
                                    <span class="font-mono font-medium tabular-nums" x-text="cand.encounter_number"></span>
                                    <span class="truncate text-slate-500 dark:text-slate-400" x-text="`Lokasi: ${cand.current_location_label}`"></span>
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center justify-between gap-1 text-[11px] text-slate-500 dark:text-slate-400">
                                    <span class="truncate" x-text="`DPJP: ${cand.dpjp_name}`"></span>
                                    <span x-text="cand.payer_name"></span>
                                </div>
                            </button>
                        </template>
                    </div>

                    {{-- Peringatan Kompatibilitas Gender (Soft Warning) --}}
                    <div
                        x-show="hasGenderMismatch"
                        class="rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-200"
                    >
                        <strong>Perhatian Kompatibilitas Ruangan:</strong> Di ruangan ini terdapat pasien aktif dengan jenis kelamin berbeda. Pastikan penempatan sudah sesuai kebijakan RS (mis. ruang ICU/keluarga).
                    </div>

                    {{-- Banner Mode Otomatis --}}
                    <template x-if="selectedCandidate">
                        <div class="space-y-3">
                            <div
                                x-show="selectedCandidate.action_mode === 'escalate'"
                                class="rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2.5 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200"
                            >
                                <strong>Eskalasi ke Rawat Inap (HL7 FHIR R4):</strong> Encounter asal (<span class="font-mono" x-text="selectedCandidate.encounter_number"></span>) akan diselesaikan dengan disposisi <em>Dirujuk Rawat Inap</em>, dan sistem otomatis membuat <strong>Encounter RI baru</strong> pada bed ini.
                            </div>

                            <div
                                x-show="selectedCandidate.action_mode === 'transfer'"
                                class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
                            >
                                <strong>Pindah Bed Rawat Inap:</strong> Pasien akan dipindahkan ke bed ini. Bed sebelumnya otomatis berubah ke status <strong>Pembersihan (Housekeeping / H)</strong>.
                            </div>

                            <div
                                x-show="selectedCandidate.action_mode === 'assign'"
                                class="rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200"
                            >
                                <strong>Penempatan Bed Rawat Inap:</strong> Encounter RI akan diaktifkan dan menempati bed ini (status bed berubah menjadi <strong>Occupied / O</strong>).
                            </div>

                            {{-- Field DPJP & SEP khusus eskalasi IGD/RJ -> RI --}}
                            <div x-show="selectedCandidate.action_mode === 'escalate'" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="assign-dpjp" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                        DPJP Rawat Inap
                                    </label>
                                    <select
                                        id="assign-dpjp"
                                        name="dpjp_practitioner_id"
                                        x-model="dpjpId"
                                        class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                                    >
                                        <option value="">Ikuti DPJP Encounter Asal</option>
                                        @foreach ($practitioners as $practitioner)
                                            <option value="{{ $practitioner->id }}">{{ $practitioner->full_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="assign-sep" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                        No. SEP Rawat Inap (Opsional)
                                    </label>
                                    <input
                                        id="assign-sep"
                                        type="text"
                                        name="sep_number"
                                        x-model="sepNumber"
                                        maxlength="48"
                                        placeholder="Opsional..."
                                        class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                                    >
                                </div>
                            </div>

                            <div>
                                <label for="assign-reason" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-200">
                                    Catatan / Alasan Penempatan (Opsional)
                                </label>
                                <textarea
                                    id="assign-reason"
                                    name="reason"
                                    rows="2"
                                    x-model="reason"
                                    maxlength="500"
                                    placeholder="Mis. Instruksi DPJP Rawat Inap, permintaan naik kelas, dsb."
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                                ></textarea>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 px-5 py-3.5 dark:border-slate-800">
                    <button
                        type="button"
                        @click="closeAssignModal()"
                        class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="!selectedEncounterId"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Konfirmasi &amp; Masukkan ke Bed
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
