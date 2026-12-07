@extends('layouts.app')

@section('title', 'Jadwal Praktik & Slot (HL7 FHIR)')
@section('page_title', 'Master RS — Jadwal Praktik Dokter & Slot (HL7 FHIR R4 Schedule & Slot)')

@section('content')
<div
    x-data="{
        scheduleDrawerOpen: {{ $errors->has('practitioner_id') || $errors->has('start_time') || $errors->has('end_time') ? 'true' : 'false' }},
        generateDrawerOpen: {{ $errors->has('schedule_id') ? 'true' : 'false' }},
        leaveDrawerOpen: {{ $errors->has('reason') ? 'true' : 'false' }},
    }"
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

    {{-- 1. Daftar Jadwal Praktik (FHIR Schedule) --}}
    <x-ui.card title="Jadwal Praktik Dokter (HL7 FHIR Schedule)" subtitle="Atur hari, jam praktik, kuota, dan durasi slot per dokter & poliklinik">
        <x-slot:actions>
            <x-ui.button variant="secondary" @click="leaveDrawerOpen = true" class="text-xs text-rose-600 dark:text-rose-400">
                Blokir Cuti Dokter
            </x-ui.button>
            <x-ui.button variant="secondary" @click="generateDrawerOpen = true" class="text-xs">
                Auto-Generate Slot
            </x-ui.button>
            <x-ui.button variant="primary" @click="scheduleDrawerOpen = true" class="text-xs">
                + Tambah Jadwal
            </x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Hari &amp; Jam Praktik</th>
                        <th class="px-4 py-3">Dokter (Practitioner)</th>
                        <th class="px-4 py-3">Poliklinik (Location)</th>
                        <th class="px-4 py-3">Kuota &amp; Durasi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($schedules as $schedule)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $schedule->dayLabel() }}</p>
                                <p class="font-mono text-xs tabular-nums text-sky-600 dark:text-cyan-400">
                                    {{ substr((string) $schedule->start_time, 0, 5) }} – {{ substr((string) $schedule->end_time, 0, 5) }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $schedule->practitionerRole?->practitioner?->full_name ?? '-' }}</p>
                                @if ($schedule->comment)
                                    <p class="text-xs text-slate-500">{{ $schedule->comment }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-700 dark:text-slate-300">
                                {{ $schedule->location?->name ?? '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-slate-700 dark:text-slate-300">
                                {{ $schedule->quota }} pasien • {{ $schedule->slot_duration_minutes }} mnt/slot
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$schedule->is_active ? 'verified' : 'neutral'">
                                    {{ $schedule->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('admin.master.schedules.toggle', $schedule) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                                            {{ $schedule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <a href="{{ route('admin.master.schedules.fhir', $schedule) }}" target="_blank" class="rounded-lg border border-sky-300 px-2.5 py-1 font-mono text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300">
                                        FHIR
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-xs text-slate-500">Belum ada jadwal praktik terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- 2. Daftar Slot Praktik (FHIR Slot) --}}
    <x-ui.card title="Daftar Slot Praktik (HL7 FHIR Slot)" subtitle="Slot tersedia (free), terpesan pasien (busy), atau diblokir cuti (busy-unavailable)">
        <x-slot:actions>
            <form method="GET" action="{{ route('admin.master.schedules.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="practitioner_id" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Dokter</option>
                    @foreach ($practitioners as $prac)
                        <option value="{{ $prac->id }}" @selected($practitionerFilter === $prac->id)>{{ $prac->full_name }}</option>
                    @endforeach
                </select>
                <input type="date" name="slot_date" value="{{ $slotDateFilter }}" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <select name="slot_status" class="h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Status</option>
                    <option value="free" @selected($slotStatusFilter === 'free')>Tersedia (free)</option>
                    <option value="busy" @selected($slotStatusFilter === 'busy')>Terpesan (busy)</option>
                    <option value="blocked" @selected($slotStatusFilter === 'blocked')>Diblokir (busy-unavailable)</option>
                </select>
                <x-ui.button type="submit" variant="secondary" class="min-h-[40px] px-3 text-xs">Filter</x-ui.button>
            </form>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Tanggal &amp; Jam Slot</th>
                        <th class="px-4 py-3">Dokter &amp; Poliklinik</th>
                        <th class="px-4 py-3">Status FHIR</th>
                        <th class="px-4 py-3">Keterangan / Alasan Blokir</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($slots as $slot)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs font-semibold tabular-nums text-slate-800 dark:text-slate-200">
                                {{ $slot->start_at->format('d/m/Y H:i') }} – {{ $slot->end_at->format('H:i') }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $slot->schedule?->practitionerRole?->practitioner?->full_name ?? '-' }}</p>
                                <p class="text-slate-500">{{ $slot->schedule?->location?->name ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                @if ($slot->status === 'free')
                                    <x-ui.badge variant="verified">free</x-ui.badge>
                                @elseif ($slot->status === 'busy')
                                    <x-ui.badge variant="primary">busy</x-ui.badge>
                                @else
                                    <x-ui.badge variant="critical">busy-unavailable</x-ui.badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-400">
                                {{ $slot->block_reason ?: '-' }}
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="flex justify-end gap-2">
                                    @if ($slot->status !== 'busy')
                                        <form method="POST" action="{{ route('admin.master.slots.toggle-block', $slot) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="block_reason" value="Diblokir oleh Admin">
                                            <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium {{ $slot->status === 'free' ? 'text-rose-600 hover:bg-rose-50 dark:text-rose-400' : 'text-emerald-600 hover:bg-emerald-50 dark:text-emerald-400' }} dark:border-slate-700">
                                                {{ $slot->status === 'free' ? 'Blokir' : 'Buka Slot' }}
                                            </button>
                                        </form>
                                    @endif
                                    <a href="{{ route('admin.master.slots.fhir', $slot) }}" target="_blank" class="rounded-lg border border-sky-300 px-2.5 py-1 font-mono text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300">
                                        FHIR
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-xs text-slate-500">Belum ada slot pada rentang ini. Klik "Auto-Generate Slot" untuk membuat slot dari jadwal aktif.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Drawer 1: Tambah Jadwal Praktik --}}
    <x-ui.drawer name="scheduleDrawerOpen" title="Tambah Jadwal Praktik Dokter">
        <form method="POST" action="{{ route('admin.master.schedules.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Dokter (Practitioner) *</label>
                <select name="practitioner_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">— Pilih Dokter —</option>
                    @foreach ($practitioners as $prac)
                        <option value="{{ $prac->id }}" @selected(old('practitioner_id') === $prac->id)>{{ $prac->full_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Poliklinik / Lokasi *</label>
                <select name="location_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">— Pilih Poliklinik —</option>
                    @foreach ($locations as $loc)
                        <option value="{{ $loc->id }}" @selected(old('location_id') === $loc->id)>{{ $loc->name }} ({{ $loc->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Hari Praktik *</label>
                <select name="day_of_week" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    @foreach ($days as $dayNum => $dayName)
                        <option value="{{ $dayNum }}" @selected((int) old('day_of_week', 1) === $dayNum)>{{ $dayName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Jam Mulai *</label>
                    <input type="time" name="start_time" value="{{ old('start_time', '08:00') }}" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Jam Selesai *</label>
                    <input type="time" name="end_time" value="{{ old('end_time', '12:00') }}" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Kuota Pasien *</label>
                    <input type="number" name="quota" value="{{ old('quota', 20) }}" min="1" max="200" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Durasi / Slot (Menit) *</label>
                    <input type="number" name="slot_duration_minutes" value="{{ old('slot_duration_minutes', 15) }}" min="5" max="120" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Catatan Jadwal</label>
                <input name="comment" value="{{ old('comment') }}" placeholder="Contoh: Poli Pagi Reguler" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <x-ui.button type="submit" variant="primary" class="w-full justify-center">Simpan Jadwal Praktik</x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Drawer 2: Auto-Generate Slot Harian / Mingguan --}}
    <x-ui.drawer name="generateDrawerOpen" title="Auto-Generate Slot Harian / Mingguan">
        <form method="POST" action="{{ route('admin.master.schedules.generate-slots') }}" class="space-y-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Target Jadwal</label>
                <select name="schedule_id" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Jadwal Aktif</option>
                    @foreach ($schedules->where('is_active', true) as $schedule)
                        <option value="{{ $schedule->id }}">
                            {{ $schedule->dayLabel() }} {{ substr((string) $schedule->start_time, 0, 5) }}–{{ substr((string) $schedule->end_time, 0, 5) }} • {{ $schedule->practitionerRole?->practitioner?->full_name }} ({{ $schedule->location?->name }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Tanggal Mulai *</label>
                    <input type="date" name="start_date" value="{{ old('start_date', now()->toDateString()) }}" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Tanggal Akhir *</label>
                    <input type="date" name="end_date" value="{{ old('end_date', now()->addDays(6)->toDateString()) }}" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>
            <p class="text-xs text-slate-500">Proses bersifat idempoten: slot yang sudah ada pada jam yang sama otomatis dilewati tanpa duplikasi (maks. 60 hari).</p>
            <x-ui.button type="submit" variant="primary" class="w-full justify-center">Generate Slot Sekarang</x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Drawer 3: Blokir Massal Slot Cuti Dokter --}}
    <x-ui.drawer name="leaveDrawerOpen" title="Blokir Slot Cuti Dokter">
        <form method="POST" action="{{ route('admin.master.schedules.block-leave') }}" class="space-y-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Dokter yang Cuti *</label>
                <select name="practitioner_id" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">— Pilih Dokter —</option>
                    @foreach ($practitioners as $prac)
                        <option value="{{ $prac->id }}">{{ $prac->full_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Mulai Cuti *</label>
                    <input type="date" name="start_date" value="{{ now()->toDateString() }}" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Selesai Cuti *</label>
                    <input type="date" name="end_date" value="{{ now()->addDays(2)->toDateString() }}" required class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">Alasan Blokir / Cuti *</label>
                <input name="reason" required placeholder="Contoh: Cuti Tahunan / Seminar Nasional" class="block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <p class="text-xs text-slate-500">Hanya slot berstatus <span class="font-mono">free</span> yang akan diblokir menjadi <span class="font-mono">busy-unavailable</span>. Slot yang sudah terpesan (<span class="font-mono">busy</span>) tetap aman dan dilaporkan untuk penjadwalan ulang.</p>
            <x-ui.button type="submit" variant="primary" class="w-full justify-center">Blokir Slot Cuti</x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
