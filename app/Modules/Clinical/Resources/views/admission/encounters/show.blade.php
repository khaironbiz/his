@extends('layouts.app')

@section('title', 'Detail Kunjungan '.$encounter->encounter_number)
@section('page_title', 'Detail Kunjungan — '.$encounter->encounter_number)

@section('content')
<div
    x-data="{
        transferModalOpen: {{ $errors->hasAny(['location_id', 'reason']) ? 'true' : 'false' }},
        dpjpModalOpen: {{ $errors->has('dpjp_practitioner_id') ? 'true' : 'false' }},
    }"
    @keydown.escape.window="transferModalOpen = false; dpjpModalOpen = false"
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
            @if (! $encounter->status->isTerminal())
                <x-slot:actions>
                    <x-ui.button
                        type="button"
                        variant="secondary"
                        @click="transferModalOpen = true"
                        class="min-h-[36px] px-3 py-1.5 text-xs"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M8 7h12m0 0-4-4m4 4-4 4M16 17H4m0 0 4 4m-4-4 4-4" />
                        </svg>
                        Transfer Bed
                    </x-ui.button>
                    <x-ui.button
                        type="button"
                        variant="secondary"
                        @click="dpjpModalOpen = true"
                        class="min-h-[36px] px-3 py-1.5 text-xs"
                    >
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M19 8v6m3-3h-6" />
                        </svg>
                        Ganti DPJP
                    </x-ui.button>
                </x-slot:actions>
            @endif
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
                    @if ($activeRoomTariff)
                        <dd class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                            <x-ui.badge :variant="$activeRoomTariff->careClass->badgeVariant()">{{ $activeRoomTariff->careClass->label() }}</x-ui.badge>
                            <span class="font-mono font-semibold tabular-nums text-slate-700 dark:text-slate-300">{{ $activeRoomTariff->formattedAmount() }} / malam</span>
                        </dd>
                    @endif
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

    @if (! $encounter->status->isTerminal())
        {{-- Modal: Transfer Lokasi / Bed --}}
        <div
            x-show="transferModalOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="transfer-location-modal-title"
        >
            <div @click="transferModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
            <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div>
                        <h3 id="transfer-location-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white">
                            Transfer Lokasi / Bed
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ $encounter->class->value === 'RI' ? 'Bed lama otomatis menjadi Housekeeping (H) dan bed baru menjadi Occupied (O)' : 'Pindahkan pasien ke poli/ruang lain' }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="transferModalOpen = false"
                        class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white"
                    >
                        Tutup (ESC)
                    </button>
                </div>

                @php($useWardHierarchy = $encounter->class->value === 'RI' || $transferWardHierarchy !== [])
                <form
                    method="POST"
                    action="{{ route('admission.clinical.encounters.transfer-location', $encounter) }}"
                    class="space-y-4 p-5"
                    @if ($useWardHierarchy)
                        x-data="{
                            wards: @js($transferWardHierarchy),
                            selectedWardId: '',
                            selectedRoomId: '',
                            selectedBedId: @js((string) old('location_id', '')),
                            init() {
                                if (this.selectedBedId) {
                                    for (const w of this.wards) {
                                        for (const r of w.rooms) {
                                            if (r.beds.some((b) => b.id === this.selectedBedId)) {
                                                this.selectedWardId = w.id;
                                                this.selectedRoomId = r.id;
                                                return;
                                            }
                                        }
                                    }
                                }
                            },
                            get currentWard() {
                                return this.wards.find((w) => w.id === this.selectedWardId) || null;
                            },
                            get availableRooms() {
                                return this.currentWard ? this.currentWard.rooms : [];
                            },
                            get currentRoom() {
                                return this.availableRooms.find((r) => r.id === this.selectedRoomId) || null;
                            },
                            get roomBeds() {
                                return this.currentRoom ? this.currentRoom.beds : [];
                            },
                            onWardChange() {
                                this.selectedRoomId = '';
                                this.selectedBedId = '';
                            },
                            onRoomChange() {
                                this.selectedBedId = '';
                            }
                        }"
                    @endif
                >
                    @csrf
                    <div class="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                        <span class="text-slate-500 dark:text-slate-400">Lokasi / Bed Saat Ini:</span>
                        <span class="ml-1 font-semibold text-slate-900 dark:text-white">
                            {{ $encounter->location?->parent?->name ? $encounter->location->parent->name.' → ' : '' }}{{ $encounter->location?->name ?? '-' }}
                        </span>
                    </div>

                    @if ($useWardHierarchy)
                        {{-- Step 1: Pilih Ward / Bangsal --}}
                        <div>
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label for="transfer_ward_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    1. Pilih Ward / Bangsal <span class="text-rose-500">*</span>
                                </label>
                                <template x-if="currentWard && currentWard.is_full">
                                    <span class="inline-flex items-center rounded-md bg-rose-100 px-2 py-0.5 font-mono text-[10px] font-bold uppercase text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">
                                        WARD FULL
                                    </span>
                                </template>
                                <template x-if="currentWard && !currentWard.is_full">
                                    <span class="inline-flex items-center rounded-md bg-emerald-100 px-2 py-0.5 font-mono text-[10px] font-semibold tabular-nums text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300" x-text="`${currentWard.available_beds}/${currentWard.total_beds} bed tersedia`"></span>
                                </template>
                            </div>
                            <select
                                id="transfer_ward_id"
                                x-model="selectedWardId"
                                @change="onWardChange()"
                                required
                                class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                            >
                                <option value="">— Pilih Ward / Bangsal —</option>
                                <template x-for="ward in wards" :key="ward.id">
                                    <option
                                        :value="ward.id"
                                        x-text="ward.is_full
                                            ? `${ward.name} (${ward.code}) — [FULL • 0/${ward.total_beds} tersedia]`
                                            : `${ward.name} (${ward.code}) — ${ward.available_beds}/${ward.total_beds} tersedia`"
                                    ></option>
                                </template>
                            </select>
                            <p
                                x-show="currentWard && currentWard.is_full"
                                class="mt-1.5 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                            >
                                Semua ruangan di ward ini sedang <strong>FULL</strong>. Silakan pilih ward lain yang masih memiliki bed tersedia.
                            </p>
                        </div>

                        {{-- Step 2: Pilih Ruangan --}}
                        <div>
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <label for="transfer_room_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                    2. Pilih Ruangan <span class="text-rose-500">*</span>
                                </label>
                                <template x-if="currentRoom && currentRoom.is_full">
                                    <span class="inline-flex items-center rounded-md bg-rose-100 px-2 py-0.5 font-mono text-[10px] font-bold uppercase text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">
                                        RUANGAN FULL
                                    </span>
                                </template>
                                <template x-if="currentRoom && !currentRoom.is_full">
                                    <span class="inline-flex items-center rounded-md bg-emerald-100 px-2 py-0.5 font-mono text-[10px] font-semibold tabular-nums text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300" x-text="`${currentRoom.available_beds}/${currentRoom.total_beds} bed tersedia`"></span>
                                </template>
                            </div>
                            <select
                                id="transfer_room_id"
                                x-model="selectedRoomId"
                                @change="onRoomChange()"
                                :disabled="!selectedWardId"
                                required
                                class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white dark:disabled:bg-slate-800/60"
                            >
                                <option value="" x-text="selectedWardId ? '— Pilih Ruangan —' : '— Pilih Ward terlebih dahulu —'"></option>
                                <template x-for="room in availableRooms" :key="room.id">
                                    <option
                                        :value="room.id"
                                        x-text="room.is_full
                                            ? `${room.name} (${room.code})${room.tariff_label ? ' • ' + room.tariff_label : ''} — [FULL]`
                                            : `${room.name} (${room.code})${room.tariff_label ? ' • ' + room.tariff_label : ''} — (${room.available_beds}/${room.total_beds} tersedia)`"
                                    ></option>
                                </template>
                            </select>
                            <p
                                x-show="currentRoom && currentRoom.is_full"
                                class="mt-1.5 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] font-medium text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-300"
                            >
                                Semua bed di ruangan ini sedang <strong>FULL</strong>. Silakan pilih ruangan lain.
                            </p>
                        </div>

                        {{-- Step 3: Pilih Bed --}}
                        <div>
                            <label for="transfer_location_id" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                3. Pilih Bed Tujuan <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="transfer_location_id"
                                name="location_id"
                                x-model="selectedBedId"
                                :disabled="!selectedRoomId || (currentRoom && currentRoom.is_full)"
                                required
                                class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white dark:disabled:bg-slate-800/60"
                            >
                                <option value="" x-text="!selectedRoomId ? '— Pilih Ruangan terlebih dahulu —' : (currentRoom && currentRoom.is_full ? '— Semua Bed FULL —' : '— Pilih Bed Tujuan —')"></option>
                                <template x-for="bed in roomBeds" :key="bed.id">
                                    <option
                                        :value="bed.id"
                                        :disabled="!bed.is_available"
                                        x-text="bed.is_available
                                            ? `${bed.name} (${bed.code}) — Tersedia`
                                            : `${bed.name} (${bed.code}) — ${bed.status_label}${bed.occupant_name && !bed.is_current ? ' (' + bed.occupant_name + ')' : ''}`"
                                    ></option>
                                </template>
                            </select>
                            @error('location_id')
                                <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>
                    @else
                        <div>
                            <label for="transfer_location_id" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                                Lokasi / Bed Tujuan <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="transfer_location_id"
                                name="location_id"
                                required
                                class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                            >
                                <option value="">— Pilih Lokasi / Bed Tujuan —</option>
                                @foreach ($transferLocations as $loc)
                                    @if ($loc->id !== $encounter->location_id)
                                        @php($locTariffId = $loc->effectiveRoomTariffId())
                                        @php($locTariff = $locTariffId ? ($tariffMap[$locTariffId] ?? null) : null)
                                        <option value="{{ $loc->id }}" @selected(old('location_id') === $loc->id)>
                                            {{ $loc->parent?->name ? $loc->parent->name.' / ' : '' }}{{ $loc->name }} ({{ $loc->code }})@if ($locTariff) — [{{ $locTariff->careClass->label() }} • {{ $locTariff->formattedAmount() }}/malam]@endif
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                            @error('location_id')
                                <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div>
                        <label for="transfer_reason" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Alasan Transfer
                        </label>
                        <input
                            id="transfer_reason"
                            name="reason"
                            value="{{ old('reason') }}"
                            placeholder="Alasan transfer (opsional)"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('reason')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <x-ui.button type="button" variant="secondary" @click="transferModalOpen = false" class="text-xs">
                            Batal
                        </x-ui.button>
                        <button
                            type="submit"
                            @if ($useWardHierarchy) :disabled="!selectedBedId" @endif
                            class="inline-flex min-h-[40px] cursor-pointer items-center justify-center rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-cyan-500 dark:text-slate-950 dark:hover:bg-cyan-400"
                        >
                            Pindahkan Lokasi
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: Ganti DPJP --}}
        <div
            x-show="dpjpModalOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="update-dpjp-modal-title"
        >
            <div @click="dpjpModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
            <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div>
                        <h3 id="update-dpjp-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white">
                            Ganti DPJP
                        </h3>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Memperbarui DPJP aktif dan menambahkan ke Encounter.participant[]
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="dpjpModalOpen = false"
                        class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white"
                    >
                        Tutup (ESC)
                    </button>
                </div>

                <form method="POST" action="{{ route('admission.clinical.encounters.update-dpjp', $encounter) }}" class="space-y-4 p-5">
                    @csrf
                    @method('PATCH')
                    <div class="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                        <span class="text-slate-500 dark:text-slate-400">DPJP Saat Ini:</span>
                        <span class="ml-1 font-semibold text-slate-900 dark:text-white">{{ $encounter->dpjp?->full_name ?? '-' }}</span>
                    </div>

                    <div>
                        <label for="dpjp_practitioner_id" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Pilih DPJP Baru <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="dpjp_practitioner_id"
                            name="dpjp_practitioner_id"
                            required
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                            @foreach ($practitioners as $prac)
                                <option value="{{ $prac->id }}" @selected(old('dpjp_practitioner_id', $encounter->dpjp_practitioner_id) === $prac->id)>
                                    {{ $prac->full_name }}
                                </option>
                            @endforeach
                        </select>
                        @error('dpjp_practitioner_id')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <x-ui.button type="button" variant="secondary" @click="dpjpModalOpen = false" class="text-xs">
                            Batal
                        </x-ui.button>
                        <x-ui.button type="submit" variant="primary" class="text-xs">
                            Simpan DPJP Baru
                        </x-ui.button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
