@extends('layouts.app')

@section('title', 'Manajemen Penomoran Dokumen')
@section('page_title', 'Master Penomoran Dokumen (Document Sequences)')

@section('content')
@php
    $monthNames = [
        0 => '00 — Tahunan (Sepanjang Tahun)',
        1 => '01 — Januari',
        2 => '02 — Februari',
        3 => '03 — Maret',
        4 => '04 — April',
        5 => '05 — Mei',
        6 => '06 — Juni',
        7 => '07 — Juli',
        8 => '08 — Agustus',
        9 => '09 — September',
        10 => '10 — Oktober',
        11 => '11 — November',
        12 => '12 — Desember',
    ];
@endphp

<div
    x-data="{
        modalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create', 'edit'], true) ? 'true' : 'false' }},
        modalMode: '{{ old('_form_mode', 'create') === 'edit' ? 'edit' : 'create' }}',
        formAction: '{{ old('_form_action', route('admin.master.document_sequences.store')) }}',
        originalLastNumber: {{ (int) old('_original_last_number', 0) }},
        catalog: @js($standardDocTypes),
        form: {
            doc_type: @js(old('doc_type', '')),
            year: {{ (int) old('year', $currentYear) }},
            month: {{ (int) old('month', $currentMonth) }},
            prefix: @js(old('prefix', '')),
            last_number: {{ (int) old('last_number', 0) }},
            force_counter_override: {{ old('force_counter_override') ? 'true' : 'false' }},
        },

        openCreate() {
            this.modalMode = 'create';
            this.formAction = '{{ route('admin.master.document_sequences.store') }}';
            this.originalLastNumber = 0;
            this.form = {
                doc_type: '',
                year: {{ $currentYear }},
                month: {{ $currentMonth }},
                prefix: '',
                last_number: 0,
                force_counter_override: false,
            };
            this.modalOpen = true;
        },

        openEdit(seq, updateUrl) {
            this.modalMode = 'edit';
            this.formAction = updateUrl;
            this.originalLastNumber = Number(seq.last_number ?? 0);
            this.form = {
                doc_type: seq.doc_type ?? '',
                year: Number(seq.year ?? {{ $currentYear }}),
                month: Number(seq.month ?? 0),
                prefix: seq.prefix ?? '',
                last_number: Number(seq.last_number ?? 0),
                force_counter_override: false,
            };
            this.modalOpen = true;
        },

        applyPreset(code) {
            const key = String(code || '').toUpperCase().trim();
            this.form.doc_type = key;
            if (this.modalMode === 'create' && this.catalog[key]) {
                this.form.prefix = this.catalog[key].default_prefix ?? '';
            }
        },

        isCounterDecreasing() {
            return this.modalMode === 'edit' && Number(this.form.last_number) < this.originalLastNumber;
        },

        previewNext() {
            const docType = String(this.form.doc_type || '').toUpperCase().trim();
            const nextNum = Math.max(0, Number(this.form.last_number || 0)) + 1;
            const year = String(Number(this.form.year || {{ $currentYear }})).padStart(4, '0');
            const month = String(Number(this.form.month || 0)).padStart(2, '0');
            const prefix = String(this.form.prefix || '').trim();

            if (docType === 'MRN') {
                const p = prefix !== '' ? prefix : 'RM';
                return `${p}-${year}${month}-${String(nextNum).padStart(6, '0')}`;
            }

            const padding = this.catalog[docType]?.padding ?? (docType.startsWith('Q_') ? 3 : 4);
            const resolvedPrefix = prefix !== '' ? prefix : (docType !== '' ? `${docType}-` : 'DOC-');
            return `${resolvedPrefix}${String(nextNum).padStart(padding, '0')}`;
        },
    }"
    @keydown.escape.window="modalOpen = false"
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

    {{-- Ringkasan KPI --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Konfigurasi Sequence</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ number_format($stats['total']) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Aktif Periode {{ sprintf('%04d-%02d', $currentYear, $currentMonth) }}</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($stats['current_period']) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Jenis Dokumen Unik</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ number_format($stats['unique_doc_types']) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Nomor Terbit</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-700 dark:text-slate-200">{{ number_format($stats['total_issued']) }}</p>
        </div>
    </div>

    {{-- Tabel & Filter --}}
    <x-ui.card title="Daftar Penomoran Dokumen" subtitle="Konfigurasi prefix dan counter nomor otomatis per jenis dokumen & periode (RM, Kunjungan, Antrean, SEP, Resep, Faktur, Jurnal, Pengadaan) terisolasi per rumah sakit">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" @click="openCreate()" class="text-xs">
                + Tambah Sequence
            </x-ui.button>
        </x-slot:actions>

        <form method="GET" action="{{ route('admin.master.document_sequences.index') }}" class="mb-5 grid grid-cols-1 gap-3 md:grid-cols-12">
            <div class="md:col-span-4">
                <input
                    type="text"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari doc_type atau prefix..."
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
            </div>
            <div class="md:col-span-3">
                <select name="doc_type" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Jenis Dokumen</option>
                    @foreach ($availableDocTypes as $docTypeOption)
                        <option value="{{ $docTypeOption }}" @selected($selectedDocType === $docTypeOption)>
                            {{ $docTypeOption }}@if(isset($standardDocTypes[$docTypeOption])) — {{ $standardDocTypes[$docTypeOption]['label'] }}@endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-1">
                <select name="year" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Tahun</option>
                    @foreach ($availableYears as $yearOption)
                        <option value="{{ $yearOption }}" @selected($selectedYear === (int) $yearOption)>{{ $yearOption }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <select name="month" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Bulan</option>
                    @foreach ($monthNames as $monthNum => $monthLabel)
                        <option value="{{ $monthNum }}" @selected($selectedMonth === $monthNum)>{{ $monthLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2 md:col-span-2">
                <x-ui.button type="submit" variant="secondary" class="w-full text-xs">Filter</x-ui.button>
                @if ($search !== '' || $selectedDocType !== '' || $selectedYear !== null || $selectedMonth !== null)
                    <a
                        href="{{ route('admin.master.document_sequences.index') }}"
                        class="inline-flex min-h-[40px] items-center justify-center rounded-xl border border-slate-300 px-3 text-xs font-medium text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto rounded-xl border border-slate-200/80 dark:border-slate-800">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="bg-slate-50/80 text-[11px] font-semibold tracking-wider text-slate-500 uppercase dark:bg-slate-900/60 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">Jenis Dokumen</th>
                        <th class="px-4 py-3">Periode</th>
                        <th class="px-4 py-3">Prefix</th>
                        <th class="px-4 py-3 text-right">Counter Terakhir</th>
                        <th class="px-4 py-3">Pratinjau Nomor Berikutnya</th>
                        <th class="px-4 py-3">Diperbarui</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 bg-white dark:divide-slate-800/70 dark:bg-slate-950/30">
                    @forelse ($sequences as $sequence)
                        <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-900/50">
                            <td class="px-4 py-3">
                                <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $sequence->doc_type }}</div>
                                <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">{{ $sequence->docTypeLabel() }}</p>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($sequence->month === 0)
                                    <span class="inline-flex items-center rounded-full bg-sky-100 px-2.5 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300">
                                        {{ $sequence->periodLabel() }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                        {{ $sequence->periodLabel() }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-slate-700 dark:text-slate-200">
                                {{ $sequence->prefix !== '' ? $sequence->prefix : '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono font-semibold tabular-nums text-slate-900 dark:text-white">
                                {{ number_format($sequence->last_number) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="inline-flex items-center rounded-lg border border-emerald-200/80 bg-emerald-50/80 px-2.5 py-1 font-mono text-[11px] font-semibold tabular-nums text-emerald-700 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300">
                                    {{ $sequence->previewNextNumber() }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">
                                {{ $sequence->updated_at?->format('Y-m-d H:i') ?? '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEdit(@js([
                                            'doc_type' => $sequence->doc_type,
                                            'year' => $sequence->year,
                                            'month' => $sequence->month,
                                            'prefix' => $sequence->prefix,
                                            'last_number' => $sequence->last_number,
                                        ]), '{{ route('admin.master.document_sequences.update', $sequence) }}')"
                                        class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                    >
                                        Edit
                                    </button>

                                    @if ($sequence->last_number === 0)
                                        <form
                                            method="POST"
                                            action="{{ route('admin.master.document_sequences.destroy', $sequence) }}"
                                            class="inline"
                                            onsubmit="return confirm('Hapus konfigurasi sequence {{ addslashes($sequence->doc_type) }} ({{ addslashes($sequence->periodLabel()) }})?')"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="rounded-lg border border-rose-300 px-2.5 py-1 text-[11px] font-medium text-rose-700 transition hover:bg-rose-50 dark:border-rose-500/40 dark:text-rose-300 dark:hover:bg-rose-500/10"
                                            >
                                                Hapus
                                            </button>
                                        </form>
                                    @else
                                        <span
                                            title="Tidak dapat dihapus karena sudah menerbitkan {{ $sequence->last_number }} nomor dokumen"
                                            class="cursor-not-allowed rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-400 dark:border-slate-800 dark:text-slate-600"
                                        >
                                            Terkunci
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-xs text-slate-500 dark:text-slate-400">
                                Belum ada konfigurasi penomoran dokumen yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Modal Tambah / Edit Document Sequence --}}
    <div
        x-show="modalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
        @click.self="modalOpen = false"
    >
        <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-slate-900 dark:text-white" x-text="modalMode === 'edit' ? 'Edit Konfigurasi Sequence' : 'Tambah Konfigurasi Sequence'"></h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Kombinasi jenis dokumen, tahun, dan bulan bersifat unik per rumah sakit.</p>
                </div>
                <button
                    type="button"
                    @click="modalOpen = false"
                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    aria-label="Tutup modal"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form method="POST" :action="formAction" class="space-y-4">
                @csrf
                <template x-if="modalMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_form_mode" :value="modalMode">
                <input type="hidden" name="_form_action" :value="formAction">
                <input type="hidden" name="_original_last_number" :value="originalLastNumber">

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                        Kode Jenis Dokumen (`doc_type`) <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="doc_type"
                        list="doc-type-presets"
                        x-model="form.doc_type"
                        @change="applyPreset($event.target.value)"
                        required
                        maxlength="32"
                        placeholder="MRN / ENC_RJ / SEP / RX / INV / JRN / PO"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                    <datalist id="doc-type-presets">
                        @foreach ($standardDocTypes as $code => $meta)
                            <option value="{{ $code }}">{{ $meta['label'] }} (Default prefix: {{ $meta['default_prefix'] }})</option>
                        @endforeach
                    </datalist>
                    <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                        Pilih dari standar HIS atau ketik kode kustom (huruf kapital, angka, `_`, `-`).
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                            Tahun <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="number"
                            name="year"
                            x-model.number="form.year"
                            required
                            min="2000"
                            max="2100"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                            Bulan (0 = Tahunan) <span class="text-rose-500">*</span>
                        </label>
                        <select
                            name="month"
                            x-model.number="form.month"
                            required
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                            @foreach ($monthNames as $monthNum => $monthLabel)
                                <option value="{{ $monthNum }}">{{ $monthLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                            Prefix Nomor
                        </label>
                        <input
                            type="text"
                            name="prefix"
                            x-model="form.prefix"
                            maxlength="24"
                            placeholder="RM / ENC-RJ- / INV-"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                            Counter Terakhir (`last_number`) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="number"
                            name="last_number"
                            x-model.number="form.last_number"
                            required
                            min="0"
                            max="999999999"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                </div>

                {{-- Live Preview --}}
                <div class="rounded-xl border border-sky-200/80 bg-sky-50/70 px-3.5 py-2.5 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-medium text-sky-800 dark:text-cyan-200">Pratinjau Nomor Berikutnya:</span>
                        <span class="font-mono text-xs font-bold tabular-nums text-sky-900 dark:text-cyan-100" x-text="previewNext()"></span>
                    </div>
                </div>

                {{-- Guard Penurunan Counter --}}
                <div
                    x-show="isCounterDecreasing()"
                    x-cloak
                    class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
                >
                    <p class="font-semibold">Peringatan Penurunan Counter</p>
                    <p class="mt-0.5 text-[11px]">
                        Counter baru (<span class="font-mono tabular-nums" x-text="form.last_number"></span>) lebih kecil dari nilai saat ini (<span class="font-mono tabular-nums" x-text="originalLastNumber"></span>). Menurunkan counter berisiko menimbulkan bentrok nomor dokumen yang sudah terbit.
                    </p>
                    <label class="mt-2 flex cursor-pointer items-center gap-2 text-[11px] font-medium">
                        <input
                            type="checkbox"
                            name="force_counter_override"
                            value="1"
                            x-model="form.force_counter_override"
                            class="h-4 w-4 rounded border-amber-400 text-amber-600 focus:ring-amber-500 dark:border-amber-500 dark:bg-slate-900"
                        >
                        <span>Saya memahami risikonya dan tetap ingin menurunkan counter</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="secondary" @click="modalOpen = false" class="text-xs">
                        Batal
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="modalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Sequence'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
