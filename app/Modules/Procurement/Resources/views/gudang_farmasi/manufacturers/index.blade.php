@extends('layouts.app')

@section('title', 'Gudang Farmasi — Master Manufacturer')
@section('page_title', 'Gudang Farmasi — Master Manufacturer (Industri Farmasi & Prinsipal Alkes/BMHP)')

@section('content')
<div
    x-data="{
        showCreateModal: @js($errors->any()),
        showEditModal: false,
        editUrl: '',
        editForm: { code: '', name: '', type: 'pharma', satusehat_org_id: '', country_code: 'ID', country: 'Indonesia', bpom_code: '', phone: '', email: '', address: '' },
        openEdit(url, data) {
            this.editUrl = url;
            this.editForm = Object.assign({ code: '', name: '', type: 'pharma', satusehat_org_id: '', country_code: 'ID', country: 'Indonesia', bpom_code: '', phone: '', email: '', address: '' }, data);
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
        <x-ui.alert-clinical level="critical" title="Validasi Manufacturer">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('gudang_farmasi.procurement.manufacturers.index', array_filter(['q' => $search])) }}"
               class="rounded-lg px-3 py-1.5 text-xs font-medium {{ empty($activeType) ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                Semua Jenis
            </a>
            @foreach ($types as $type)
                <a href="{{ route('gudang_farmasi.procurement.manufacturers.index', array_filter(['type' => $type->value, 'q' => $search])) }}"
                   class="rounded-lg px-3 py-1.5 text-xs font-medium {{ $activeType === $type->value ? 'bg-sky-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">
                    {{ $type->label() }}
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('gudang_farmasi.procurement.manufacturers.index') }}" class="flex items-center gap-2">
                @if ($activeType)
                    <input type="hidden" name="type" value="{{ $activeType }}">
                @endif
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari kode, nama, BPOM, IHS..."
                       class="w-56 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                    Cari
                </button>
            </form>

            <button type="button" @click="showCreateModal = true"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-sky-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-sky-700">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                Tambah Manufacturer
            </button>
        </div>
    </div>

    <x-ui.card title="Daftar Manufacturer / Produsen" subtitle="Dikelola Gudang Farmasi — mendukung SATUSEHAT Organization ID untuk FHIR Medication.manufacturer">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">Kode</th>
                        <th class="py-2.5 pr-3 font-medium">Nama Manufacturer</th>
                        <th class="py-2.5 pr-3 font-medium">Jenis</th>
                        <th class="py-2.5 pr-3 font-medium">Negara</th>
                        <th class="py-2.5 pr-3 font-medium">BPOM / SATUSEHAT Org ID</th>
                        <th class="py-2.5 pr-3 font-medium">Kontak</th>
                        <th class="py-2.5 pr-3 font-medium">Status</th>
                        <th class="py-2.5 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($manufacturers as $mfr)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $mfr->code }}</td>
                            <td class="py-2.5 pr-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $mfr->name }}</div>
                                @if ($mfr->address)
                                    <div class="text-[11px] text-slate-500">{{ $mfr->address }}</div>
                                @endif
                                @php $activeDistributors = $mfr->vendorManufacturers->where('is_active', true); @endphp
                                @if ($activeDistributors->isNotEmpty())
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($activeDistributors as $dist)
                                            <span class="rounded bg-sky-50 px-1.5 py-0.5 text-[10px] font-medium text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">
                                                PBF: {{ $dist->vendor?->name ?? '-' }}@if ($dist->is_primary) ★@endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge variant="primary">{{ $mfr->typeLabel() }}</x-ui.badge>
                            </td>
                            <td class="py-2.5 pr-3 text-slate-700 dark:text-slate-300">
                                <span class="font-mono text-[11px] text-slate-500">{{ $mfr->country_code }}</span> · {{ $mfr->country }}
                            </td>
                            <td class="py-2.5 pr-3 font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                <div>BPOM/IPAK: {{ $mfr->bpom_code ?: '—' }}</div>
                                @if ($mfr->satusehat_org_id)
                                    <div class="text-sky-600 dark:text-cyan-400">IHS Org: {{ $mfr->satusehat_org_id }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 text-[11px] text-slate-600 dark:text-slate-400">
                                <div>{{ $mfr->phone ?: '—' }}</div>
                                <div>{{ $mfr->email ?: '' }}</div>
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$mfr->is_active ? 'verified' : 'neutral'">
                                    {{ $mfr->is_active ? 'AKTIF' : 'NONAKTIF' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                            @click="openEdit(@js(route('gudang_farmasi.procurement.manufacturers.update', $mfr)), @js([
                                                'code' => $mfr->code,
                                                'name' => $mfr->name,
                                                'type' => $mfr->type,
                                                'satusehat_org_id' => $mfr->satusehat_org_id ?? '',
                                                'country_code' => $mfr->country_code,
                                                'country' => $mfr->country,
                                                'bpom_code' => $mfr->bpom_code ?? '',
                                                'phone' => $mfr->phone ?? '',
                                                'email' => $mfr->email ?? '',
                                                'address' => $mfr->address ?? '',
                                            ]))"
                                            class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('gudang_farmasi.procurement.manufacturers.toggle', $mfr) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="cursor-pointer rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                                            {{ $mfr->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-500">
                                Belum ada data manufacturer. Klik <strong>+ Tambah Manufacturer</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- MODAL: Tambah Manufacturer --}}
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs" @click.self="showCreateModal = false">
        <div class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Manufacturer</h3>
                    <p class="text-xs text-slate-500">Industri Farmasi atau Prinsipal Alkes/BMHP (mendukung SATUSEHAT Organization ID).</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">✕</button>
            </div>
            <form method="POST" action="{{ route('gudang_farmasi.procurement.manufacturers.store') }}" class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Manufacturer *</label>
                    <input type="text" name="code" value="{{ old('code') }}" required placeholder="MFR-SANBE"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis *</label>
                    <select name="type" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(old('type', 'pharma') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Resmi Manufacturer *</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="PT Sanbe Farma"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">SATUSEHAT Org ID (Opsional)</label>
                    <input type="text" name="satusehat_org_id" value="{{ old('satusehat_org_id') }}" placeholder="100028451"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Izin BPOM / IPAK</label>
                    <input type="text" name="bpom_code" value="{{ old('bpom_code') }}" placeholder="IF-001234"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Negara (ISO-2)</label>
                    <input type="text" name="country_code" value="{{ old('country_code', 'ID') }}" maxlength="2" placeholder="ID"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Negara Asal</label>
                    <input type="text" name="country" value="{{ old('country', 'Indonesia') }}" placeholder="Indonesia"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Telepon</label>
                    <input type="text" name="phone" value="{{ old('phone') }}" placeholder="022-6030550"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Email</label>
                    <input type="email" name="email" value="{{ old('email') }}" placeholder="info@sanbe-farma.com"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Alamat</label>
                    <input type="text" name="address" value="{{ old('address') }}" placeholder="Jl. Industri No. 1, Bandung"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 sm:col-span-2">
                    <button type="button" @click="showCreateModal = false" class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 dark:border-slate-700 dark:text-slate-300">Batal</button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700">Simpan Manufacturer</button>
                </div>
            </form>
        </div>
    </div>

    {{-- MODAL: Edit Manufacturer --}}
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs" @click.self="showEditModal = false">
        <div class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Manufacturer</h3>
                <button type="button" @click="showEditModal = false" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">✕</button>
            </div>
            <form method="POST" :action="editUrl" class="grid grid-cols-1 gap-3 p-5 sm:grid-cols-2">
                @csrf
                @method('PUT')
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Manufacturer *</label>
                    <input type="text" name="code" x-model="editForm.code" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Jenis *</label>
                    <select name="type" x-model="editForm.type" required
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Resmi Manufacturer *</label>
                    <input type="text" name="name" x-model="editForm.name" required
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">SATUSEHAT Org ID</label>
                    <input type="text" name="satusehat_org_id" x-model="editForm.satusehat_org_id"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">No. Izin BPOM / IPAK</label>
                    <input type="text" name="bpom_code" x-model="editForm.bpom_code"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Negara (ISO-2)</label>
                    <input type="text" name="country_code" x-model="editForm.country_code" maxlength="2"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Negara Asal</label>
                    <input type="text" name="country" x-model="editForm.country"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Telepon</label>
                    <input type="text" name="phone" x-model="editForm.phone"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Email</label>
                    <input type="email" name="email" x-model="editForm.email"
                           class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Alamat</label>
                    <input type="text" name="address" x-model="editForm.address"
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
