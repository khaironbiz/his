@extends('layouts.app')

@section('title', 'Lokasi & Bed Unit — Manager Organisasi')
@section('page_title', 'Lokasi & Bed Unit Kelolaan')

@section('content')
<div x-data="{ createOpen: false, createPhysicalType: 'ro' }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Lokasi & Bed dalam Cakupan Organisasi" subtitle="Menampilkan ruangan, bangsal, dan tempat tidur yang terikat ke organisasi kelolaan Anda">
        <x-slot:actions>
            @if ($organizations->isNotEmpty())
                <x-ui.button variant="primary" @click="createOpen = true">+ Tambah Lokasi / Bed</x-ui.button>
            @endif
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Lokasi</th>
                        <th class="px-4 py-3">Organisasi</th>
                        <th class="px-4 py-3">Tipe Fisik</th>
                        <th class="px-4 py-3">Kelas &amp; Tarif Kamar</th>
                        <th class="px-4 py-3">Status Operasional</th>
                        <th class="py-3 pl-4 text-right">Ubah Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($locations as $loc)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $loc->name }}</p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $loc->code }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">{{ $loc->organization?->name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    <x-ui.badge variant="primary">{{ $loc->physical_type->display() }}</x-ui.badge>
                                    @if ($loc->encounter_class)
                                        <x-ui.badge :variant="$loc->encounter_class->badgeVariant()">{{ $loc->encounter_class->shortLabel() }}</x-ui.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @php($effectiveTariffId = $loc->effectiveRoomTariffId())
                                @php($locTariff = $effectiveTariffId ? ($tariffMap[$effectiveTariffId] ?? null) : null)
                                @if ($locTariff)
                                    <x-ui.badge :variant="$locTariff->careClass->badgeVariant()">{{ $locTariff->careClass->label() }}</x-ui.badge>
                                    <p class="mt-0.5 font-mono font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ $locTariff->formattedAmount() }}</p>
                                    @if ($loc->physical_type === \App\Modules\Master\Domain\Enums\FhirLocationPhysicalType::BD)
                                        <p class="text-[10px] text-slate-400">Mengikuti ruang {{ $loc->parent?->code ?? 'induk' }}</p>
                                    @endif
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-ui.badge variant="verified">{{ $loc->operational_status->display() }}</x-ui.badge></td>
                            <td class="py-3 pl-4 text-right">
                                <form method="POST" action="{{ route('org_manager.locations.update-status', $loc) }}" class="inline-flex items-center gap-1.5">
                                    @csrf
                                    @method('PATCH')
                                    <select name="operational_status" class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                        @foreach ($operationalStatuses as $st)
                                            <option value="{{ $st->value }}" @selected($loc->operational_status === $st)>{{ $st->value }} — {{ $st->display() }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-xs text-slate-400">Belum ada lokasi/bed dalam cakupan pengelolaan lokasi Anda.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    @if ($organizations->isNotEmpty())
        <x-ui.drawer name="createOpen" title="Tambah Lokasi / Bed Unit" subtitle="Terikat ke organisasi yang berada dalam cakupan kelola Anda">
            <form method="POST" action="{{ route('org_manager.locations.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi Pengelola</label>
                    <select name="organization_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Lokasi</label>
                        <input name="code" required placeholder="BED-01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Fisik</label>
                        <select name="physical_type" x-model="createPhysicalType" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            @foreach ($physicalTypes as $pt)
                                <option value="{{ $pt->value }}">{{ $pt->value }} — {{ $pt->display() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lokasi / Bed</label>
                    <input name="name" required placeholder="Kamar Melati 101 - Bed A" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div x-show="createPhysicalType === 'wa'" x-cloak>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis Encounter Ward (1 Jenis per Ward) *</label>
                    <select name="encounter_class" :disabled="createPhysicalType !== 'wa'" :required="createPhysicalType === 'wa'" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Pilih Jenis Encounter Ward --</option>
                        @foreach ($wardEncounterClasses as $wec)
                            <option value="{{ $wec->value }}">{{ $wec->label() }} ({{ $wec->fhirCode() }})</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="createPhysicalType === 'ro'" x-cloak>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tarif Kamar Rawat Inap (1 Tarif per Ruangan)</label>
                    <select name="room_tariff_id" :disabled="createPhysicalType !== 'ro'" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Non-Rawat Inap / Belum Ditetapkan --</option>
                        @foreach ($roomTariffs as $rt)
                            <option value="{{ $rt->id }}">{{ $rt->displayLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="createPhysicalType === 'bd'" x-cloak class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                    Harga Bed otomatis mengikuti tarif ruangan induknya.
                </div>
                <input type="hidden" name="mode" value="instance">
                <input type="hidden" name="fhir_status" value="active">
                <input type="hidden" name="operational_status" value="U">
                <x-ui.button type="submit" variant="primary" class="w-full">Simpan Lokasi</x-ui.button>
            </form>
        </x-ui.drawer>
    @endif
</div>
@endsection
