@extends('layouts.app')

@section('title', 'Antrean & Booking Slot Poli (Admisi)')
@section('page_title', 'Admisi — Antrean & Booking Slot Poliklinik (FHIR Appointment)')

@section('content')
<div x-data="{ bookDrawerOpen: {{ $errors->any() || $preselectedPatientId !== '' ? 'true' : 'false' }} }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Daftar Reservasi &amp; Antrean Poliklinik" subtitle="Booking slot jadwal praktik (master.schedule_slots) dan check-in otomatis menjadi Encounter Rawat Jalan">
        <x-slot:actions>
            <form method="GET" action="{{ route('admission.clinical.appointments.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="date" name="date" value="{{ $dateFilter }}" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <select name="status" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($statusFilter === $st->value)>{{ $st->label() }}</option>
                    @endforeach
                </select>
                <x-ui.button type="submit" variant="secondary" class="min-h-[40px] px-3 text-xs">Filter</x-ui.button>
            </form>
            <x-ui.button variant="primary" @click="bookDrawerOpen = true">+ Booking Slot Poli</x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">No. Antrean</th>
                        <th class="px-4 py-3">Pasien</th>
                        <th class="px-4 py-3">Poliklinik &amp; Dokter</th>
                        <th class="px-4 py-3">Jadwal Slot</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($appointments as $appointment)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs font-semibold tabular-nums text-sky-600 dark:text-cyan-400">
                                {{ $appointment->queue_number ?? '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $appointment->patient?->full_name }}</p>
                                <p class="font-mono text-xs tabular-nums text-slate-500">{{ $appointment->patient?->mrn }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium text-slate-800 dark:text-slate-200">{{ $appointment->location?->name ?? '-' }}</p>
                                <p class="text-slate-500">{{ $appointment->practitioner?->full_name ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-slate-600 dark:text-slate-300">
                                {{ $appointment->scheduled_at?->format('d/m/Y H:i') ?? '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$appointment->status->badgeVariant()">{{ $appointment->status->label() }}</x-ui.badge>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="flex justify-end gap-2">
                                    @if ($appointment->status->value === 'booked')
                                        <form method="POST" action="{{ route('admission.clinical.appointments.check-in', $appointment) }}">
                                            @csrf
                                            <x-ui.button type="submit" variant="primary" class="min-h-[34px] px-3 text-xs">Check-In</x-ui.button>
                                        </form>
                                        <form method="POST" action="{{ route('admission.clinical.appointments.cancel', $appointment) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="cancel_reason" value="Dibatalkan oleh petugas admisi">
                                            <x-ui.button type="submit" variant="secondary" class="min-h-[34px] px-3 text-xs text-rose-600">Batal</x-ui.button>
                                        </form>
                                    @elseif ($appointment->encounter)
                                        <a href="{{ route('admission.clinical.encounters.show', $appointment->encounter) }}" class="rounded-lg border border-sky-300 px-2.5 py-1.5 text-xs font-medium text-sky-700 dark:border-cyan-500/40 dark:text-cyan-300">
                                            Lihat Encounter
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-xs text-slate-500">Belum ada reservasi antrean.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.drawer name="bookDrawerOpen" title="Booking Slot Jadwal Poliklinik">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admission.clinical.appointments.store') }}" class="space-y-4">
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

            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Slot Jadwal Tersedia (Free) *</label>
                <select name="schedule_slot_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">— Pilih Slot Praktik —</option>
                    @foreach ($availableSlots as $slot)
                        <option value="{{ $slot->id }}" @selected(old('schedule_slot_id') === $slot->id)>
                            {{ $slot->start_at?->format('d/m H:i') }}–{{ $slot->end_at?->format('H:i') }} | {{ $slot->schedule?->location?->name ?? 'Poli' }} — {{ $slot->schedule?->practitionerRole?->practitioner?->full_name ?? 'Dokter' }}
                        </option>
                    @endforeach
                </select>
            </div>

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
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Keluhan / Catatan</label>
                <textarea name="reason_text" rows="2" class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('reason_text') }}</textarea>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full justify-center">Simpan Booking Slot</x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
