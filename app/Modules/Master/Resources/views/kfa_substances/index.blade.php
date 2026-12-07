@extends('layouts.app')

@section('title', 'Master Zat Aktif (KFA BZA)')
@section('page_title', 'Master Global Zat Aktif — KFA BZA (master.terminology_concepts)')

@section('content')
<div
    x-data="{
        showCreateModal: @js($errors->any() && ! old('_edit_id')),
        showEditModal: false,
        editUrl: '',
        editForm: { code: '', display: '', substance_code: '', atc_code: '', default_uom: 'mg', definition: '', is_active: true },
        openEdit(url, data) {
            this.editUrl = url;
            this.editForm = Object.assign({ code: '', display: '', substance_code: '', atc_code: '', default_uom: 'mg', definition: '', is_active: true }, data);
            this.showEditModal = true;
        }
    }"
    @keydown.escape.window="showCreateModal = false; showEditModal = false"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Master Zat Aktif (BZA)">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="GET" action="{{ route('master.kfa_substances.index') }}" class="flex w-full max-w-md items-center gap-2">
            <input
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Cari kode KFA BZA, nama zat aktif, atau golongan..."
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white"
            >
            <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                Cari
            </button>
        </form>

        <button
            type="button"
            @click="showCreateModal = true"
            class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-sky-700"
        >
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            Tambah Zat Aktif (BZA)
        </button>
    </div>

    <x-ui.card title="Katalog Global Bahan Zat Aktif (KFA BZA)" subtitle="Disimpan pada master.terminology_concepts (CodeSystem: KFA / http://sys-ids.kemkes.go.id/kfa) untuk referensi lintas tenant">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">Kode KFA BZA</th>
                        <th class="py-2.5 pr-3 font-medium">Nama Zat Aktif</th>
                        <th class="py-2.5 pr-3 font-medium">Kode CDS Alergi</th>
                        <th class="py-2.5 pr-3 font-medium">Kode ATC</th>
                        <th class="py-2.5 pr-3 font-medium">Satuan Default</th>
                        <th class="py-2.5 pr-3 font-medium">Status</th>
                        <th class="py-2.5 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($concepts as $concept)
                        @php $attrs = is_array($concept->attributes) ? $concept->attributes : []; @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-2.5 pr-3 font-mono font-semibold text-sky-700 dark:text-cyan-400">{{ $concept->code }}</td>
                            <td class="py-2.5 pr-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $concept->display }}</div>
                                @if ($concept->definition)
                                    <div class="text-[11px] text-slate-500">{{ $concept->definition }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 font-mono text-slate-700 dark:text-slate-300">{{ $attrs['substance_code'] ?? '—' }}</td>
                            <td class="py-2.5 pr-3 font-mono text-slate-600 dark:text-slate-400">{{ $attrs['atc_code'] ?? '—' }}</td>
                            <td class="py-2.5 pr-3 font-mono text-slate-700 dark:text-slate-300">{{ $attrs['default_uom'] ?? 'mg' }}</td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$concept->is_active ? 'verified' : 'neutral'">
                                    {{ $concept->is_active ? 'AKTIF' : 'NONAKTIF' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEdit(@js(route('master.kfa_substances.update', $concept)), @js([
                                            'code' => $concept->code,
                                            'display' => $concept->display,
                                            'substance_code' => $attrs['substance_code'] ?? '',
                                            'atc_code' => $attrs['atc_code'] ?? '',
                                            'default_uom' => $attrs['default_uom'] ?? 'mg',
                                            'definition' => $concept->definition ?? '',
                                            'is_active' => (bool) $concept->is_active,
                                        ]))"
                                        class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                    >
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('master.kfa_substances.toggle', $concept) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                            {{ $concept->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-500">Belum ada data zat aktif KFA BZA.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- MODAL: Tambah Zat Aktif KFA BZA --}}
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs" @click.self="showCreateModal = false">
        <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Zat Aktif (KFA BZA)</h3>
                    <p class="text-xs text-slate-500">Disimpan sebagai terminologi global pada master.terminology_concepts.</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">✕</button>
            </div>
            <form method="POST" action="{{ route('master.kfa_substances.store') }}" class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode KFA BZA *</label>
                    <input type="text" name="code" value="{{ old('code') }}" required placeholder="91000049"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode CDS Alergi / DDI</label>
                    <input type="text" name="substance_code" value="{{ old('substance_code') }}" placeholder="PARACETAMOL / PENICILLIN"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Zat Aktif (Display) *</label>
                    <input type="text" name="display" value="{{ old('display') }}" required placeholder="Paracetamol / Amoxicillin Trihydrate"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode ATC (Opsional)</label>
                    <input type="text" name="atc_code" value="{{ old('atc_code') }}" placeholder="N02BE01"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Satuan UCUM Default</label>
                    <input type="text" name="default_uom" value="{{ old('default_uom', 'mg') }}" placeholder="mg / mcg / IU / g / mL"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Golongan / Keterangan</label>
                    <input type="text" name="definition" value="{{ old('definition') }}" placeholder="Analgesik & antipiretik"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 sm:col-span-2">
                    <button type="button" @click="showCreateModal = false" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 dark:border-slate-700 dark:text-slate-300">Batal</button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">Simpan Zat Aktif</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL: Edit Zat Aktif KFA BZA --}}
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs" @click.self="showEditModal = false">
        <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Zat Aktif (KFA BZA)</h3>
                <button type="button" @click="showEditModal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">✕</button>
            </div>
            <form method="POST" :action="editUrl" class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                @csrf
                @method('PUT')
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode KFA BZA *</label>
                    <input type="text" name="code" x-model="editForm.code" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode CDS Alergi / DDI</label>
                    <input type="text" name="substance_code" x-model="editForm.substance_code"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Zat Aktif (Display) *</label>
                    <input type="text" name="display" x-model="editForm.display" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode ATC</label>
                    <input type="text" name="atc_code" x-model="editForm.atc_code"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Satuan UCUM Default</label>
                    <input type="text" name="default_uom" x-model="editForm.default_uom"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Golongan / Keterangan</label>
                    <input type="text" name="definition" x-model="editForm.definition"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 sm:col-span-2">
                    <button type="button" @click="showEditModal = false" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 dark:border-slate-700 dark:text-slate-300">Batal</button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
