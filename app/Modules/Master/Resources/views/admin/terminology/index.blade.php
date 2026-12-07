@extends('layouts.app')

@section('title', 'Manajemen Code Systems & Terminologi')
@section('page_title', 'Master Code Systems & Terminology Concepts')

@section('content')
<div
    x-data="{
        systemModalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create_system', 'edit_system'], true) ? 'true' : 'false' }},
        systemModalMode: '{{ old('_form_mode', 'create_system') === 'edit_system' ? 'edit' : 'create' }}',
        systemAction: '{{ old('_form_action', route('admin.master.code_systems.store')) }}',
        systemForm: {
            code: @js(old('code', '')),
            uri: @js(old('uri', '')),
            name: @js(old('name', '')),
            description: @js(old('description', '')),
        },

        conceptModalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create_concept', 'edit_concept'], true) ? 'true' : 'false' }},
        conceptModalMode: '{{ old('_form_mode', 'create_concept') === 'edit_concept' ? 'edit' : 'create' }}',
        conceptAction: '{{ old('_form_action', route('admin.master.terminology_concepts.store')) }}',
        conceptForm: {
            code_system_id: @js(old('code_system_id', $selectedCodeSystemId)),
            code: @js(old('code', '')),
            display: @js(old('display', '')),
            parent_code: @js(old('parent_code', '')),
            definition: @js(old('definition', '')),
            attributes_json: @js(old('attributes_json', '')),
            is_active: {{ old('is_active', '1') ? 'true' : 'false' }},
        },

        openCreateSystem() {
            this.systemModalMode = 'create';
            this.systemAction = '{{ route('admin.master.code_systems.store') }}';
            this.systemForm = { code: '', uri: '', name: '', description: '' };
            this.systemModalOpen = true;
        },

        openEditSystem(sys, updateUrl) {
            this.systemModalMode = 'edit';
            this.systemAction = updateUrl;
            this.systemForm = {
                code: sys.code ?? '',
                uri: sys.uri ?? '',
                name: sys.name ?? '',
                description: sys.description ?? '',
            };
            this.systemModalOpen = true;
        },

        openCreateConcept(defaultSystemId = '') {
            this.conceptModalMode = 'create';
            this.conceptAction = '{{ route('admin.master.terminology_concepts.store') }}';
            this.conceptForm = {
                code_system_id: defaultSystemId || '{{ $selectedCodeSystemId }}',
                code: '',
                display: '',
                parent_code: '',
                definition: '',
                attributes_json: '',
                is_active: true,
            };
            this.conceptModalOpen = true;
        },

        openEditConcept(concept, updateUrl) {
            this.conceptModalMode = 'edit';
            this.conceptAction = updateUrl;
            this.conceptForm = {
                code_system_id: concept.code_system_id ?? '',
                code: concept.code ?? '',
                display: concept.display ?? '',
                parent_code: concept.parent_code ?? '',
                definition: concept.definition ?? '',
                attributes_json: concept.attributes ? JSON.stringify(concept.attributes, null, 2) : '',
                is_active: Boolean(concept.is_active),
            };
            this.conceptModalOpen = true;
        },
    }"
    @keydown.escape.window="systemModalOpen = false; conceptModalOpen = false"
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

    <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-2.5 text-xs text-sky-900 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-200">
        <strong>Master Global (Lintas Tenant):</strong> Tabel <code class="font-mono">master.code_systems</code> dan <code class="font-mono">master.terminology_concepts</code> bersifat referensi global standar HL7 FHIR / SATUSEHAT (ICD-10, ICD-9-CM, SNOMED-CT, LOINC, KFA, UCUM).
    </div>

    {{-- Ringkasan KPI --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Code Systems</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['total_systems'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Terminology Concepts</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['total_concepts'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Concept Aktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['active_concepts'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Concept Nonaktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-500 dark:text-slate-400">{{ $stats['inactive_concepts'] }}</p>
        </div>
    </div>

    {{-- Bagian 1: Master Code Systems --}}
    <x-ui.card title="Code Systems (master.code_systems)" subtitle="Registri sistem pengkodean standar HL7 FHIR R4 & SATUSEHAT">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" @click="openCreateSystem()" class="text-xs">
                + Tambah Code System
            </x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2.5 pr-4">Kode</th>
                        <th class="px-4 py-2.5">Nama &amp; Deskripsi</th>
                        <th class="px-4 py-2.5">Canonical URI</th>
                        <th class="px-4 py-2.5 text-right">Jumlah Concepts</th>
                        <th class="py-2.5 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($codeSystems as $sys)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-3 pr-4">
                                <span class="rounded-lg bg-sky-50 px-2.5 py-1 font-mono font-semibold text-sky-700 dark:bg-cyan-500/10 dark:text-cyan-300">
                                    {{ $sys->code }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $sys->name }}</p>
                                @if ($sys->description)
                                    <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">{{ $sys->description }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-600 dark:text-slate-300">
                                {{ $sys->uri }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums font-semibold text-slate-800 dark:text-slate-200">
                                {{ $sys->concepts_count }}
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="{{ route('admin.master.code_systems.index', ['code_system_id' => $sys->id]) }}#concepts-section"
                                        class="rounded-lg border border-sky-300 bg-sky-50/60 px-2.5 py-1 text-[11px] font-medium text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300 dark:hover:bg-cyan-500/20"
                                    >
                                        Lihat Concepts
                                    </a>
                                    <button
                                        type="button"
                                        @click="openCreateConcept('{{ $sys->id }}')"
                                        class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                    >
                                        + Concept
                                    </button>
                                    <button
                                        type="button"
                                        @click="openEditSystem(@js([
                                            'code' => $sys->code,
                                            'uri' => $sys->uri,
                                            'name' => $sys->name,
                                            'description' => $sys->description,
                                        ]), '{{ route('admin.master.code_systems.update', $sys) }}')"
                                        class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                    >
                                        Edit
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                                Belum ada Code System terdaftar.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Bagian 2: Terminology Concepts --}}
    <div id="concepts-section">
        <x-ui.card title="Terminology Concepts (master.terminology_concepts)" subtitle="Daftar kode konsep klinis, farmasi, dan satuan lintas Code System">
            <x-slot:actions>
                <x-ui.button type="button" variant="primary" @click="openCreateConcept()" class="text-xs">
                    + Tambah Concept
                </x-ui.button>
            </x-slot:actions>

            <form method="GET" action="{{ route('admin.master.code_systems.index') }}" class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-12">
                <div class="md:col-span-4">
                    <input
                        type="text"
                        name="q"
                        value="{{ $search }}"
                        placeholder="Cari kode, display, parent_code, atau definisi..."
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>
                <div class="md:col-span-4">
                    <select name="code_system_id" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">Semua Code System</option>
                        @foreach ($codeSystems as $sys)
                            <option value="{{ $sys->id }}" @selected($selectedCodeSystemId === $sys->id)>
                                {{ $sys->code }} — {{ $sys->name }}
                            </option>
                        @endforeach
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
                    @if ($search !== '' || $selectedCodeSystemId !== '' || $selectedStatus !== '')
                        <a href="{{ route('admin.master.code_systems.index') }}" class="inline-flex min-h-[40px] items-center rounded-xl border border-slate-300 px-3 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                            Reset
                        </a>
                    @endif
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                    <thead class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-2.5 pr-4">System</th>
                            <th class="px-4 py-2.5">Code</th>
                            <th class="px-4 py-2.5">Display &amp; Definisi</th>
                            <th class="px-4 py-2.5">Parent / Attributes</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="py-2.5 pl-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                        @forelse ($concepts as $concept)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="py-3 pr-4">
                                    <x-ui.badge variant="primary">{{ $concept->codeSystem?->code ?? '-' }}</x-ui.badge>
                                </td>
                                <td class="px-4 py-3 font-mono font-semibold text-slate-900 dark:text-white">
                                    {{ $concept->code }}
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900 dark:text-white">{{ $concept->display }}</p>
                                    @if ($concept->definition)
                                        <p class="mt-0.5 line-clamp-2 text-[11px] text-slate-500 dark:text-slate-400">{{ $concept->definition }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[11px] text-slate-600 dark:text-slate-300">
                                    @if ($concept->parent_code)
                                        <span class="inline-block rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] dark:bg-slate-800">
                                            parent: {{ $concept->parent_code }}
                                        </span>
                                    @endif
                                    @if (! empty($concept->attributes))
                                        <p class="mt-1 max-w-xs truncate font-mono text-[10px] text-slate-500 dark:text-slate-400" title="{{ json_encode($concept->attributes) }}">
                                            {{ json_encode($concept->attributes, JSON_UNESCAPED_SLASHES) }}
                                        </p>
                                    @elseif (! $concept->parent_code)
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <x-ui.badge :variant="$concept->is_active ? 'verified' : 'neutral'">
                                        {{ $concept->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </x-ui.badge>
                                </td>
                                <td class="py-3 pl-4 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditConcept(@js([
                                                'code_system_id' => $concept->code_system_id,
                                                'code' => $concept->code,
                                                'display' => $concept->display,
                                                'parent_code' => $concept->parent_code,
                                                'definition' => $concept->definition,
                                                'attributes' => $concept->attributes,
                                                'is_active' => $concept->is_active,
                                            ]), '{{ route('admin.master.terminology_concepts.update', $concept) }}')"
                                            class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.master.terminology_concepts.toggle', $concept) }}" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button
                                                type="submit"
                                                class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                            >
                                                {{ $concept->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                                    Belum ada Terminology Concept yang sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($concepts->hasPages())
                <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                    {{ $concepts->links() }}
                </div>
            @endif
        </x-ui.card>
    </div>

    {{-- Modal: Tambah / Edit CodeSystem --}}
    <div
        x-show="systemModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="code-system-modal-title"
    >
        <div @click="systemModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 id="code-system-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white" x-text="systemModalMode === 'edit' ? 'Edit Code System' : 'Tambah Code System Baru'"></h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Registri sistem terminologi global (`master.code_systems`)</p>
                </div>
                <button type="button" @click="systemModalOpen = false" class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" :action="systemAction" class="space-y-4 p-5">
                @csrf
                <template x-if="systemModalMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_form_mode" :value="systemModalMode === 'edit' ? 'edit_system' : 'create_system'">
                <input type="hidden" name="_form_action" :value="systemAction">

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="sys_code" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Kode System <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="sys_code"
                            name="code"
                            x-model="systemForm.code"
                            required
                            maxlength="64"
                            placeholder="ICD-10 / LOINC / SNOMED-CT"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('code')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="sys_name" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Nama System <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="sys_name"
                            name="name"
                            x-model="systemForm.name"
                            required
                            maxlength="180"
                            placeholder="ICD-10 (Diagnosis)"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('name')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="sys_uri" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Canonical URI <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="sys_uri"
                        name="uri"
                        x-model="systemForm.uri"
                        required
                        maxlength="255"
                        placeholder="http://hl7.org/fhir/sid/icd-10"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                    @error('uri')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="sys_description" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Deskripsi
                    </label>
                    <textarea
                        id="sys_description"
                        name="description"
                        rows="2"
                        maxlength="2000"
                        x-model="systemForm.description"
                        placeholder="Keterangan ruang lingkup sistem kode (opsional)"
                        class="block w-full rounded-xl border border-slate-300 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="systemModalOpen = false" class="text-xs">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="systemModalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Code System'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Tambah / Edit TerminologyConcept --}}
    <div
        x-show="conceptModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="concept-modal-title"
    >
        <div @click="conceptModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 id="concept-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white" x-text="conceptModalMode === 'edit' ? 'Edit Terminology Concept' : 'Tambah Terminology Concept'"></h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Entri kode konsep global (`master.terminology_concepts`)</p>
                </div>
                <button type="button" @click="conceptModalOpen = false" class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" :action="conceptAction" class="space-y-4 p-5">
                @csrf
                <template x-if="conceptModalMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_form_mode" :value="conceptModalMode === 'edit' ? 'edit_concept' : 'create_concept'">
                <input type="hidden" name="_form_action" :value="conceptAction">

                <div>
                    <label for="concept_code_system_id" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Code System <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="concept_code_system_id"
                        name="code_system_id"
                        x-model="conceptForm.code_system_id"
                        required
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                        <option value="">— Pilih Code System —</option>
                        @foreach ($codeSystems as $sys)
                            <option value="{{ $sys->id }}">{{ $sys->code }} — {{ $sys->name }}</option>
                        @endforeach
                    </select>
                    @error('code_system_id')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="concept_code" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Kode Concept <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="concept_code"
                            name="code"
                            x-model="conceptForm.code"
                            required
                            maxlength="64"
                            placeholder="A00.0 / 8867-4 / 91000049"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('code')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="concept_parent_code" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Parent Code (Opsional)
                        </label>
                        <input
                            id="concept_parent_code"
                            name="parent_code"
                            x-model="conceptForm.parent_code"
                            maxlength="64"
                            placeholder="Mis. A00 / KFA-BZA"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                </div>

                <div>
                    <label for="concept_display" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Display Name <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="concept_display"
                        name="display"
                        x-model="conceptForm.display"
                        required
                        maxlength="255"
                        placeholder="Nama tampilan konsep (mis. Essential hypertension)"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                    @error('display')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="concept_definition" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Definisi / Keterangan
                    </label>
                    <textarea
                        id="concept_definition"
                        name="definition"
                        rows="2"
                        maxlength="2000"
                        x-model="conceptForm.definition"
                        placeholder="Definisi klinis / catatan konsep (opsional)"
                        class="block w-full rounded-xl border border-slate-300 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    ></textarea>
                </div>

                <div>
                    <label for="concept_attributes_json" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Attributes JSON (Opsional)
                    </label>
                    <textarea
                        id="concept_attributes_json"
                        name="attributes_json"
                        rows="3"
                        x-model="conceptForm.attributes_json"
                        placeholder='{"unit": "/min", "category": "vital-signs"}'
                        class="block w-full rounded-xl border border-slate-300 bg-white p-3 font-mono text-[11px] dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    ></textarea>
                    @error('attributes_json')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="conceptForm.is_active" class="h-4 w-4 rounded border-slate-300 text-sky-600">
                    <span>Concept Aktif</span>
                </label>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="conceptModalOpen = false" class="text-xs">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="conceptModalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Concept'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
