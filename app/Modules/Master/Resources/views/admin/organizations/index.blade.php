@extends('layouts.app')

@section('title', 'Organisasi HL7 FHIR')
@section('page_title', 'Master & IAM — Struktur Organisasi (HL7 FHIR R4 / SATUSEHAT)')

@section('content')
<div
    x-data="{
        orgDrawerOpen: {{ $errors->any() ? 'true' : 'false' }},
        isEdit: false,
        formAction: '{{ route('admin.master.organizations.store') }}',
        form: {
            code: '{{ old('code', '') }}',
            type_code: '{{ old('type_code', 'dept') }}',
            name: '{{ old('name', '') }}',
            alias: '{{ old('alias', '') }}',
            parent_id: '{{ old('parent_id', '') }}',
            fhir_id: '{{ old('fhir_id', '') }}',
            phone: '{{ old('phone', '') }}',
            email: '{{ old('email', '') }}',
            address_line: '{{ old('address_line', '') }}',
            province_code: '{{ old('province_code', '') }}',
            city_code: '{{ old('city_code', '') }}',
            district_code: '{{ old('district_code', '') }}',
            village_code: '{{ old('village_code', '') }}',
            postal_code: '{{ old('postal_code', '') }}',
            is_active: true
        },
        fhirModalOpen: false,
        fhirPreview: '',
        openCreate() {
            this.isEdit = false;
            this.formAction = '{{ route('admin.master.organizations.store') }}';
            this.form = { code: '', type_code: 'dept', name: '', alias: '', parent_id: '', fhir_id: '', phone: '', email: '', address_line: '', province_code: '', city_code: '', district_code: '', village_code: '', postal_code: '', is_active: true };
            this.orgDrawerOpen = true;
        },
        openEdit(org, updateUrl) {
            this.isEdit = true;
            this.formAction = updateUrl;
            this.form = {
                code: org.code ?? '',
                type_code: org.type_code ?? 'dept',
                name: org.name ?? '',
                alias: org.alias ?? '',
                parent_id: org.parent_id ?? '',
                fhir_id: org.fhir_id ?? '',
                phone: org.phone ?? '',
                email: org.email ?? '',
                address_line: org.address_line ?? '',
                province_code: org.province_code ?? '',
                city_code: org.city_code ?? '',
                district_code: org.district_code ?? '',
                village_code: org.village_code ?? '',
                postal_code: org.postal_code ?? '',
                is_active: Boolean(org.is_active)
            };
            this.orgDrawerOpen = true;
        }
    }"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Hirarki Organisasi RS (HL7 FHIR R4 Organization)" subtitle="Mendukung partOf (induk-anak), organization-type HL7, dan ekstensi wilayah Kemendagri SATUSEHAT">
        <x-slot:actions>
            <a href="{{ route('admin.iam.users.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kelola Staf IAM
            </a>
            <x-ui.button variant="primary" @click="openCreate()">+ Tambah Organisasi FHIR</x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Unit</th>
                        <th class="px-4 py-3">Tipe HL7 FHIR</th>
                        <th class="px-4 py-3">Induk (partOf)</th>
                        <th class="px-4 py-3">Manager / PIC</th>
                        <th class="px-4 py-3">FHIR ID / Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($organizations as $org)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">
                                    <a href="{{ route('admin.master.organizations.show', $org) }}" class="hover:text-sky-600 dark:hover:text-cyan-400">
                                        {{ $org->name }}
                                    </a>
                                    @if (($org->children_count ?? 0) > 0)
                                        <span class="ml-1.5 inline-flex items-center rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                            {{ $org->children_count }} child
                                        </span>
                                    @endif
                                </p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">
                                    {{ $org->code }}
                                    @if ($org->alias)
                                        <span class="text-slate-400">• {{ $org->alias }}</span>
                                    @endif
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <x-ui.badge variant="primary">{{ $org->type_code->value }} — {{ $org->type_code->display() }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                {{ $org->parent?->name ?? 'Root / Tenant RS' }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if (($org->active_managers_count ?? 0) > 0)
                                    @php $primaryMgr = $org->activeManagers->first(); @endphp
                                    <p class="font-medium text-slate-800 dark:text-slate-200">{{ $primaryMgr?->user?->name ?? '-' }}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ $primaryMgr?->displayTitle() }}
                                        @if ($org->active_managers_count > 1)
                                            <span class="font-mono text-sky-600 dark:text-cyan-400">(+{{ $org->active_managers_count - 1 }})</span>
                                        @endif
                                    </p>
                                @else
                                    <span class="text-slate-400">Belum ditunjuk</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-ui.badge :variant="$org->is_active ? 'verified' : 'neutral'">
                                        {{ $org->is_active ? 'ACTIVE' : 'INACTIVE' }}
                                    </x-ui.badge>
                                    @if ($org->fhir_id)
                                        <span class="font-mono text-[11px] text-slate-500">{{ $org->fhir_id }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a
                                        href="{{ route('admin.master.organizations.show', $org) }}"
                                        class="rounded-lg border border-emerald-300 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-500/40 dark:text-emerald-300 dark:hover:bg-emerald-500/10"
                                    >
                                        Detail
                                    </a>
                                    <button
                                        type="button"
                                        @click="openEdit(@js($org), '{{ route('admin.master.organizations.update', $org) }}')"
                                        class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        @click="fhirPreview = JSON.stringify(@js($org->fhir_payload), null, 2); fhirModalOpen = true"
                                        class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 font-mono text-xs text-slate-700 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
                                    >
                                        FHIR JSON
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-xs text-slate-500">Belum ada organisasi/unit kerja RS.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Slide-over Drawer: Tambah / Edit Organisasi HL7 FHIR --}}
    <x-ui.drawer name="orgDrawerOpen" title="Organisasi (HL7 FHIR R4)">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" :action="formAction" class="space-y-4">
            @csrf
            <template x-if="isEdit">
                <input type="hidden" name="_method" value="PUT">
            </template>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Unit *</label>
                    <input name="code" x-model="form.code" required placeholder="mis. IGD-01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe HL7 FHIR *</label>
                    <select name="type_code" x-model="form.type_code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->value }} — {{ $type->labelId() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Resmi Organisasi / Unit *</label>
                <input name="name" x-model="form.name" required placeholder="mis. Instalasi Gawat Darurat" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Alias / Singkatan</label>
                    <input name="alias" x-model="form.alias" placeholder="mis. IGD" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Induk Organisasi (partOf)</label>
                    <select name="parent_id" x-model="form.parent_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Root / Langsung di Bawah RS --</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="phone" x-model="form.phone" placeholder="Telepon Unit (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <input name="email" type="email" x-model="form.email" placeholder="Email Unit (telecom)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <input name="fhir_id" x-model="form.fhir_id" placeholder="SATUSEHAT FHIR ID (opsional)" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="rounded border-slate-300 text-sky-600">
                    Status Aktif (FHIR active)
                </label>
            </div>

            <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">Alamat &amp; Kode Wilayah SATUSEHAT (Opsional)</p>
                <input name="address_line" x-model="form.address_line" placeholder="Alamat Gedung / Lantai" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                <div class="grid grid-cols-2 gap-2">
                    <input name="province_code" x-model="form.province_code" placeholder="Kode Prov (31)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="city_code" x-model="form.city_code" placeholder="Kode Kab/Kota (3171)" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="district_code" x-model="form.district_code" placeholder="Kode Kec" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <input name="village_code" x-model="form.village_code" placeholder="Kode Kel/Desa" class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full">
                <span x-text="isEdit ? 'Simpan Perubahan &amp; Perbarui FHIR JSON' : 'Simpan Organisasi &amp; Generate FHIR JSON'"></span>
            </x-ui.button>
        </form>
    </x-ui.drawer>

    {{-- Modal Preview FHIR JSON --}}
    <div x-show="fhirModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div @click="fhirModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">HL7 FHIR R4 — Organization JSON</h3>
                <button type="button" @click="fhirModalOpen = false" class="cursor-pointer text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white">Tutup (ESC)</button>
            </div>
            <pre class="max-h-[70vh] overflow-auto bg-slate-950 p-4 font-mono text-xs text-cyan-300" x-text="fhirPreview"></pre>
        </div>
    </div>
</div>
@endsection
