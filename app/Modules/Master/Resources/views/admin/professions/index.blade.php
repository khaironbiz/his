@extends('layouts.app')

@section('title', 'Manajemen Master Profesi (PPA)')
@section('page_title', 'Master Profesi & Tenaga Kesehatan (PPA)')

@section('content')
<div
    x-data="{
        modalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create', 'edit'], true) ? 'true' : 'false' }},
        modalMode: '{{ old('_form_mode', 'create') === 'edit' ? 'edit' : 'create' }}',
        formAction: '{{ old('_form_action', route('admin.master.professions.store')) }}',
        form: {
            code: @js(old('code', '')),
            name: @js(old('name', '')),
            is_clinical: {{ old('is_clinical', '1') ? 'true' : 'false' }},
            is_active: {{ old('is_active', '1') ? 'true' : 'false' }},
            fhir_code: @js(old('fhir_code', '')),
            description: @js(old('description', '')),
        },

        openCreate() {
            this.modalMode = 'create';
            this.formAction = '{{ route('admin.master.professions.store') }}';
            this.form = {
                code: '',
                name: '',
                is_clinical: true,
                is_active: true,
                fhir_code: '',
                description: '',
            };
            this.modalOpen = true;
        },

        openEdit(profession, updateUrl) {
            this.modalMode = 'edit';
            this.formAction = updateUrl;
            this.form = {
                code: profession.code ?? '',
                name: profession.name ?? '',
                is_clinical: Boolean(profession.is_clinical),
                is_active: Boolean(profession.is_active),
                fhir_code: profession.fhir_code ?? '',
                description: profession.description ?? '',
            };
            this.modalOpen = true;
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
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Profesi</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['total'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Profesi Aktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['active'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Profesi Klinis (PPA)</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['clinical'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Profesi Non-Klinis</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-600 dark:text-slate-300">{{ $stats['non_clinical'] }}</p>
        </div>
    </div>

    {{-- Tabel & Filter --}}
    <x-ui.card title="Daftar Master Profesi" subtitle="Katalog profesi Profesional Pemberi Asuhan (PPA) & non-klinis untuk tenaga kesehatan, CPPT SOAP, dan kesiapan SATUSEHAT/SISDMK">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" @click="openCreate()" class="text-xs">
                + Tambah Profesi
            </x-ui.button>
        </x-slot:actions>

        <form method="GET" action="{{ route('admin.master.professions.index') }}" class="mb-5 grid grid-cols-1 gap-3 md:grid-cols-12">
            <div class="md:col-span-5">
                <input
                    type="text"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari kode, nama profesi, kode FHIR/SISDMK, atau deskripsi..."
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
            </div>
            <div class="md:col-span-3">
                <select name="type" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Kategori</option>
                    <option value="clinical" @selected($selectedType === 'clinical')>Klinis (PPA)</option>
                    <option value="non_clinical" @selected($selectedType === 'non_clinical')>Non-Klinis</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <select name="status" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($selectedStatus === 'active')>Aktif</option>
                    <option value="inactive" @selected($selectedStatus === 'inactive')>Nonaktif</option>
                </select>
            </div>
            <div class="flex items-center gap-2 md:col-span-2">
                <x-ui.button type="submit" variant="secondary" class="w-full text-xs">Filter</x-ui.button>
                @if ($search !== '' || $selectedType !== '' || $selectedStatus !== '')
                    <a
                        href="{{ route('admin.master.professions.index') }}"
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
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Nama Profesi & Deskripsi</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3">Kode FHIR / SISDMK</th>
                        <th class="px-4 py-3 text-right">Praktisi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 bg-white dark:divide-slate-800/70 dark:bg-slate-950/30">
                    @forelse ($professions as $profession)
                        <tr class="transition hover:bg-slate-50/70 dark:hover:bg-slate-900/50">
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white">
                                {{ $profession->code }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900 dark:text-slate-100">{{ $profession->name }}</div>
                                @if ($profession->description)
                                    <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">{{ $profession->description }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($profession->is_clinical)
                                    <span class="inline-flex items-center rounded-full bg-sky-100 px-2.5 py-0.5 text-[11px] font-semibold text-sky-700 dark:bg-cyan-500/15 dark:text-cyan-300">
                                        Klinis (PPA)
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                        Non-Klinis
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-slate-600 dark:text-slate-300">
                                {{ $profession->fhir_code ?: '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-200">
                                {{ $profession->practitioners_count }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($profession->is_active)
                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">
                                        Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">
                                        Nonaktif
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEdit(@js([
                                            'code' => $profession->code,
                                            'name' => $profession->name,
                                            'is_clinical' => $profession->is_clinical,
                                            'is_active' => $profession->is_active,
                                            'fhir_code' => $profession->fhir_code,
                                            'description' => $profession->description,
                                        ]), '{{ route('admin.master.professions.update', $profession) }}')"
                                        class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                    >
                                        Edit
                                    </button>

                                    <form method="POST" action="{{ route('admin.master.professions.toggle', $profession) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="rounded-lg border px-2.5 py-1 text-[11px] font-medium transition {{ $profession->is_active
                                                ? 'border-amber-300 text-amber-700 hover:bg-amber-50 dark:border-amber-500/40 dark:text-amber-300 dark:hover:bg-amber-500/10'
                                                : 'border-emerald-300 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300 dark:hover:bg-emerald-500/10' }}"
                                        >
                                            {{ $profession->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>

                                    @if ($profession->practitioners_count === 0)
                                        <form
                                            method="POST"
                                            action="{{ route('admin.master.professions.destroy', $profession) }}"
                                            class="inline"
                                            onsubmit="return confirm('Hapus profesi {{ addslashes($profession->name) }} ({{ addslashes($profession->code) }})?')"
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
                                            title="Tidak dapat dihapus karena masih digunakan oleh {{ $profession->practitioners_count }} tenaga kesehatan"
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
                                Belum ada data profesi yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Modal Tambah / Edit Profesi --}}
    <div
        x-show="modalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
        @click.self="modalOpen = false"
    >
        <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-slate-900 dark:text-white" x-text="modalMode === 'edit' ? 'Edit Master Profesi' : 'Tambah Master Profesi'"></h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Kode profesi bersifat unik per rumah sakit (otomatis huruf kapital).</p>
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

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                            Kode Profesi <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            name="code"
                            x-model="form.code"
                            required
                            maxlength="32"
                            placeholder="DR-SP / PRW / APT"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                            Kode FHIR / SISDMK
                        </label>
                        <input
                            type="text"
                            name="fhir_code"
                            x-model="form.fhir_code"
                            maxlength="64"
                            placeholder="doctor / nurse / pharmacist"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                        Nama Profesi <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        name="name"
                        x-model="form.name"
                        required
                        maxlength="120"
                        placeholder="Dokter Spesialis / Perawat / Apoteker"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">
                        Deskripsi / Lingkup PPA
                    </label>
                    <textarea
                        name="description"
                        x-model="form.description"
                        rows="2"
                        maxlength="255"
                        placeholder="Contoh: Dokter Penanggung Jawab Pelayanan (DPJP) spesialis & subspesialis"
                        class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    ></textarea>
                </div>

                <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200/80 bg-slate-50/70 p-3 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-950/40">
                    <label class="flex cursor-pointer items-center gap-2.5 text-xs font-medium text-slate-700 dark:text-slate-200">
                        <input type="hidden" name="is_clinical" value="0">
                        <input
                            type="checkbox"
                            name="is_clinical"
                            value="1"
                            x-model="form.is_clinical"
                            class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500 dark:border-slate-600 dark:bg-slate-900"
                        >
                        <span>Profesi Klinis (PPA)</span>
                    </label>

                    <label class="flex cursor-pointer items-center gap-2.5 text-xs font-medium text-slate-700 dark:text-slate-200">
                        <input type="hidden" name="is_active" value="0">
                        <input
                            type="checkbox"
                            name="is_active"
                            value="1"
                            x-model="form.is_active"
                            class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 dark:border-slate-600 dark:bg-slate-900"
                        >
                        <span>Status Aktif</span>
                    </label>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="secondary" @click="modalOpen = false" class="text-xs">
                        Batal
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="modalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Profesi'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
