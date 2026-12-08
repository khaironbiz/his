@extends('layouts.app')

@section('title', 'Tarif Kamar Rawat Inap')
@section('page_title', 'Master Billing — Tarif Kamar Rawat Inap (Kelas 3 s.d. President Suite)')

@section('content')
<div
    x-data="{
        drawerOpen: {{ $errors->any() ? 'true' : 'false' }},
        isEdit: false,
        formAction: '{{ route('admin.billing.inpatient_tariffs.store') }}',
        form: {
            code: '{{ old('code', '') }}',
            name: '{{ old('name', '') }}',
            care_class: '{{ old('care_class', 'kelas_3') }}',
            amount: '{{ old('amount', '') }}',
            effective_from: '{{ old('effective_from', '') }}',
            effective_to: '{{ old('effective_to', '') }}',
            is_active: {{ old('is_active', true) ? 'true' : 'false' }}
        },
        openCreate(defaultClass = 'kelas_3') {
            this.isEdit = false;
            this.formAction = '{{ route('admin.billing.inpatient_tariffs.store') }}';
            this.form = {
                code: '',
                name: '',
                care_class: defaultClass,
                amount: '',
                effective_from: '',
                effective_to: '',
                is_active: true
            };
            this.drawerOpen = true;
        },
        openEdit(tariff, updateUrl) {
            this.isEdit = true;
            this.formAction = updateUrl;
            this.form = {
                code: tariff.code ?? '',
                name: tariff.name ?? '',
                care_class: tariff.care_class ?? 'kelas_3',
                amount: tariff.amount ?? 0,
                effective_from: tariff.effective_from ? String(tariff.effective_from).slice(0, 10) : '',
                effective_to: tariff.effective_to ? String(tariff.effective_to).slice(0, 10) : '',
                is_active: Boolean(tariff.is_active)
            };
            this.drawerOpen = true;
        }
    }"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Aturan Domain Banner --}}
    <div class="rounded-2xl border border-sky-200 bg-sky-50/70 px-4 py-3 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-100">
        <p class="font-semibold">Aturan Tarif Kamar &amp; Bed Rawat Inap:</p>
        <p class="mt-0.5 text-sky-800/90 dark:text-cyan-200/90">
            Setiap kelas perawatan (<strong>Kelas 3, Kelas 2, Kelas 1, VIP B, VIP A, VVIP, President Suite</strong>) memiliki tarif tersendiri.
            Setiap <strong>Ruangan / Kamar (<code>ro</code>)</strong> hanya dapat memiliki <strong>satu tarif</strong>, dan harga seluruh <strong>Tempat Tidur / Bed (<code>bd</code>)</strong> di dalam ruangan tersebut otomatis mengikuti harga ruangannya.
        </p>
    </div>

    {{-- Ringkasan 7 Kelas Rawat Inap --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
        @foreach ($classSummaries as $summary)
            @php($cls = $summary['class'])
            <a
                href="{{ route('admin.billing.inpatient_tariffs.index', ['care_class' => $cls->value]) }}"
                @class([
                    'rounded-2xl border p-3.5 transition-colors',
                    'border-sky-500 bg-sky-50/80 dark:border-cyan-400 dark:bg-cyan-500/10' => $classFilter === $cls->value,
                    'border-slate-200 bg-white hover:border-sky-300 dark:border-slate-800 dark:bg-slate-900/70 dark:hover:border-slate-700' => $classFilter !== $cls->value,
                ])
            >
                <div class="flex items-center justify-between gap-1">
                    <x-ui.badge :variant="$cls->badgeVariant()">{{ $cls->label() }}</x-ui.badge>
                    <span class="font-mono text-[11px] tabular-nums text-slate-400">{{ $summary['count'] }}</span>
                </div>
                <p class="mt-2 font-mono text-xs font-semibold tabular-nums text-slate-900 dark:text-white">
                    @if ($summary['min_amount'] !== null)
                        Rp {{ number_format($summary['min_amount'], 0, ',', '.') }}
                        @if ($summary['max_amount'] !== null && $summary['max_amount'] > $summary['min_amount'])
                            <span class="block text-[10px] font-normal text-slate-400">s.d. Rp {{ number_format($summary['max_amount'], 0, ',', '.') }}</span>
                        @endif
                    @else
                        <span class="font-sans font-normal text-slate-400">Belum diatur</span>
                    @endif
                </p>
            </a>
        @endforeach
    </div>

    {{-- Filter & Aksi --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <a href="{{ route('admin.billing.inpatient_tariffs.index') }}" @class([
                'rounded-xl px-3 py-1.5 text-xs font-medium transition-colors',
                'bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950' => $classFilter === '',
                'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' => $classFilter !== '',
            ])>Semua ({{ $allTariffsCount }})</a>
            @foreach ($careClasses as $cls)
                <a href="{{ route('admin.billing.inpatient_tariffs.index', ['care_class' => $cls->value]) }}" @class([
                    'rounded-xl px-3 py-1.5 text-xs font-medium transition-colors',
                    'bg-sky-600 text-white dark:bg-cyan-500 dark:text-slate-950' => $classFilter === $cls->value,
                    'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' => $classFilter !== $cls->value,
                ])>{{ $cls->label() }}</a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($allTariffsCount < 7)
                <form method="POST" action="{{ route('admin.billing.inpatient_tariffs.seed-defaults') }}">
                    @csrf
                    <x-ui.button type="submit" variant="secondary">Isi 7 Tarif Default Kelas RI</x-ui.button>
                </form>
            @endif
            <a href="{{ route('admin.master.locations.index', ['type' => 'ro']) }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                Atur Tarif di Master Ruangan →
            </a>
            <x-ui.button variant="primary" @click="openCreate('{{ $classFilter ?: 'kelas_3' }}')">+ Tambah Tarif Kamar</x-ui.button>
        </div>
    </div>

    {{-- Tabel Tarif Kamar --}}
    <x-ui.card title="Daftar Tarif Kamar Rawat Inap" subtitle="Perubahan nominal tarif otomatis memperbarui harga seluruh kamar dan bed yang tertaut">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Tarif</th>
                        <th class="px-4 py-3">Kelas Rawat Inap</th>
                        <th class="px-4 py-3 text-right">Tarif / Malam</th>
                        <th class="px-4 py-3 text-center">Ruangan Tertaut</th>
                        <th class="px-4 py-3">Masa Berlaku</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($tariffs as $tariff)
                        @php($cls = $tariff->careClassEnum())
                        @php($linkedRooms = $roomCounts[$tariff->id] ?? 0)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $tariff->name }}</p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $tariff->code ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3">
                                @if ($cls)
                                    <x-ui.badge :variant="$cls->badgeVariant()">{{ $cls->label() }}</x-ui.badge>
                                @else
                                    <x-ui.badge variant="neutral">{{ $tariff->care_class }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-semibold tabular-nums text-slate-900 dark:text-white">
                                Rp {{ number_format((float) $tariff->amount, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center rounded-lg bg-slate-100 px-2 py-0.5 font-mono text-xs font-medium tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                    {{ $linkedRooms }} ruang
                                </span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs tabular-nums text-slate-500 dark:text-slate-400">
                                @if ($tariff->effective_from || $tariff->effective_to)
                                    {{ $tariff->effective_from?->format('Y-m-d') ?? '∞' }} s.d. {{ $tariff->effective_to?->format('Y-m-d') ?? '∞' }}
                                @else
                                    Berlaku terus
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$tariff->is_active ? 'verified' : 'neutral'">
                                    {{ $tariff->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEdit(@js($tariff), '{{ route('admin.billing.inpatient_tariffs.update', $tariff) }}')"
                                        class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('admin.billing.inpatient_tariffs.toggle', $tariff) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                        >
                                            {{ $tariff->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-sm text-slate-400">
                                Belum ada tarif kamar rawat inap. Klik <strong>Isi 7 Tarif Default Kelas RI</strong> atau <strong>+ Tambah Tarif Kamar</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer Tambah / Edit Tarif --}}
    <div x-show="drawerOpen" x-cloak class="fixed inset-0 z-50 flex justify-end bg-slate-950/60 backdrop-blur-xs">
        <div @click.outside="drawerOpen = false" class="flex h-full w-full max-w-lg flex-col border-l border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                <div>
                    <h2 class="text-base font-semibold text-slate-900 dark:text-white" x-text="isEdit ? 'Edit Tarif Kamar Rawat Inap' : 'Tambah Tarif Kamar Rawat Inap'"></h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Tarif berlaku per malam untuk ruangan yang menggunakan tarif ini beserta seluruh bed di dalamnya.</p>
                </div>
                <button type="button" @click="drawerOpen = false" class="cursor-pointer rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">✕</button>
            </div>

            <form method="POST" :action="formAction" class="flex-1 space-y-4 overflow-y-auto p-6">
                @csrf
                <template x-if="isEdit">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                @if ($errors->any())
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                        <ul class="list-disc space-y-0.5 pl-4">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Tarif *</label>
                        <input name="code" x-model="form.code" required maxlength="48" placeholder="TRF-RI-VIPA" class="block h-10 w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kelas Rawat Inap *</label>
                        <select name="care_class" x-model="form.care_class" required class="block h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            @foreach ($careClasses as $cls)
                                <option value="{{ $cls->value }}">{{ $cls->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Tarif Kamar *</label>
                    <input name="name" x-model="form.name" required maxlength="180" placeholder="Tarif Kamar Rawat Inap VIP A" class="block h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Tarif per Malam (Rp) *</label>
                    <input type="number" step="0.01" min="0" name="amount" x-model="form.amount" required placeholder="1500000" class="block h-10 w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku Mulai (Opsional)</label>
                        <input type="date" name="effective_from" x-model="form.effective_from" class="block h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Berlaku Sampai (Opsional)</label>
                        <input type="date" name="effective_to" x-model="form.effective_to" class="block h-10 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                </div>

                <div class="flex items-center gap-2 pt-1">
                    <input type="hidden" name="is_active" value="0">
                    <input id="tariff_is_active" type="checkbox" name="is_active" value="1" x-model="form.is_active" class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                    <label for="tariff_is_active" class="text-xs font-medium text-slate-700 dark:text-slate-300">Tarif aktif &amp; dapat dipilih pada Master Ruangan</label>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="drawerOpen = false">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" x-text="isEdit ? 'Simpan Perubahan' : 'Simpan Tarif'"></x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
