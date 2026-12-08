@extends('layouts.app')

@section('title', 'Jadwal & Slot Unit — Manager Organisasi')
@section('page_title', 'Jadwal Praktik & Slot Unit Kelolaan')

@section('content')
<div x-data="{ createOpen: false }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Jadwal Praktik Unit" subtitle="Jadwal praktik dokter/PPA yang berada di lokasi milik organisasi kelolaan Anda">
        <x-slot:actions>
            @if ($locations->isNotEmpty())
                <x-ui.button variant="primary" @click="createOpen = true">+ Tambah Jadwal Unit</x-ui.button>
            @endif
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Praktisi</th>
                        <th class="px-4 py-3">Lokasi / Unit</th>
                        <th class="px-4 py-3">Hari &amp; Jam</th>
                        <th class="px-4 py-3">Kuota</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($schedules as $sch)
                        <tr>
                            <td class="py-3 pr-4 font-medium text-slate-900 dark:text-white">{{ $sch->practitionerRole?->practitioner?->full_name ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs">
                                <p>{{ $sch->location?->name ?? '-' }}</p>
                                <p class="text-slate-400">{{ $sch->location?->organization?->name ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums">{{ $days[$sch->day_of_week] ?? $sch->day_of_week }} • {{ substr((string) $sch->start_time, 0, 5) }}–{{ substr((string) $sch->end_time, 0, 5) }}</td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums">{{ $sch->quota }} ({{ $sch->slot_duration_minutes }}m)</td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$sch->is_active ? 'verified' : 'neutral'">{{ $sch->is_active ? 'AKTIF' : 'NONAKTIF' }}</x-ui.badge>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <form method="POST" action="{{ route('org_manager.schedules.toggle', $sch) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="cursor-pointer rounded-lg border border-amber-300 px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-500/40 dark:text-amber-300">
                                        {{ $sch->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-xs text-slate-400">Belum ada jadwal praktik dalam cakupan organisasi Anda.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.card title="Slot Kunjungan Mendatang" subtitle="Kelola blokir / buka slot jadwal pada unit Anda">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Waktu Slot</th>
                        <th class="px-4 py-3">Praktisi &amp; Lokasi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($slots as $slot)
                        <tr>
                            <td class="py-3 pr-4 font-mono text-xs tabular-nums">{{ $slot->start_at?->format('Y-m-d H:i') }} – {{ $slot->end_at?->format('H:i') }}</td>
                            <td class="px-4 py-3 text-xs">{{ $slot->schedule?->practitionerRole?->practitioner?->full_name ?? '-' }} • {{ $slot->schedule?->location?->name ?? '-' }}</td>
                            <td class="px-4 py-3"><x-ui.badge variant="primary">{{ strtoupper((string) $slot->status) }}</x-ui.badge></td>
                            <td class="py-3 pl-4 text-right">
                                <form method="POST" action="{{ route('org_manager.slots.toggle-block', $slot) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">
                                        Toggle Blokir
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-xs text-slate-400">Belum ada slot aktif untuk unit Anda.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    @if ($locations->isNotEmpty())
        <x-ui.drawer open="createOpen" title="Tambah Jadwal Praktik Unit" subtitle="Hanya tersedia untuk lokasi milik organisasi kelolaan Anda">
            <form method="POST" action="{{ route('org_manager.schedules.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Dokter / Praktisi</label>
                    <select name="practitioner_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($practitioners as $p)
                            <option value="{{ $p->id }}">{{ $p->full_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Lokasi Poliklinik / Unit</label>
                    <select name="location_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($locations as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->code }} — {{ $loc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Hari</label>
                        <select name="day_of_week" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            @foreach ($days as $num => $label)
                                <option value="{{ $num }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Mulai</label>
                        <input type="time" name="start_time" value="08:00" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Selesai</label>
                        <input type="time" name="end_time" value="12:00" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kuota</label>
                        <input type="number" name="quota" value="20" min="1" max="200" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Durasi Slot (menit)</label>
                        <input type="number" name="slot_duration_minutes" value="15" min="5" max="120" required class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                </div>
                <input type="hidden" name="is_active" value="1">
                <x-ui.button type="submit" variant="primary" class="w-full">Simpan Jadwal Unit</x-ui.button>
            </form>
        </x-ui.drawer>
    @endif
</div>
@endsection
