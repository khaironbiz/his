@extends('layouts.app')

@section('title', $scope->label().' — Kategori Barang')
@section('page_title', $scope->label().' — Manajemen Kategori Barang & Prefix SKU')

@section('content')
<div
    x-data="{
        showEditModal: false,
        editUrl: '',
        editForm: { code: '', name: '', sku_prefix: '', description: '' },
        openEdit(url, data) {
            this.editUrl = url;
            this.editForm = Object.assign({ code: '', name: '', sku_prefix: '', description: '' }, data);
            this.showEditModal = true;
        }
    }"
    @keydown.escape.window="showEditModal = false"
    class="w-full space-y-5"
>
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <x-ui.alert-clinical level="critical" title="Validasi Kategori Barang">
            {{ $errors->first() }}
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Tambah Kategori Barang — {{ $scope->label() }}" subtitle="Prefix SKU dipakai saat Auto-Generate kode SKU (<PREFIX>-00001).">
        <form method="POST" action="{{ route($routePrefix.'.store') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-6">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Kategori *</label>
                <input type="text" name="code" required value="{{ old('code') }}" placeholder="KAT-OBG"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Kategori *</label>
                <input type="text" name="name" required value="{{ old('name') }}" placeholder="Obat Generik / ATK / Bahan Basah"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Prefix SKU</label>
                <input type="text" name="sku_prefix" value="{{ old('sku_prefix') }}" placeholder="OBG / ATK / GZB"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Keterangan</label>
                <input type="text" name="description" value="{{ old('description') }}" placeholder="Catatan kategori"
                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                    + Tambah Kategori
                </button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Daftar Kategori Barang ({{ $scope->label() }})" subtitle="Terisolasi per ruang lingkup gudang dan tenant aktif.">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <th class="py-2.5 pr-3 font-medium">Kode</th>
                        <th class="py-2.5 pr-3 font-medium">Nama Kategori</th>
                        <th class="py-2.5 pr-3 font-medium">Prefix SKU</th>
                        <th class="py-2.5 pr-3 text-right font-medium">Jumlah SKU</th>
                        <th class="py-2.5 pr-3 font-medium">Status</th>
                        <th class="py-2.5 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($categories as $cat)
                        <tr>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-slate-900 dark:text-white">{{ $cat->code }}</td>
                            <td class="py-2.5 pr-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $cat->name }}</div>
                                @if ($cat->description)
                                    <div class="text-[11px] text-slate-500">{{ $cat->description }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 pr-3 font-mono text-sky-700 dark:text-sky-400">
                                {{ $cat->sku_prefix ? $cat->sku_prefix.'-00001' : '-' }}
                            </td>
                            <td class="py-2.5 pr-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                {{ $cat->items_count ?? 0 }}
                            </td>
                            <td class="py-2.5 pr-3">
                                <x-ui.badge :variant="$cat->is_active ? 'verified' : 'neutral'">
                                    {{ $cat->is_active ? 'AKTIF' : 'NON-AKTIF' }}
                                </x-ui.badge>
                            </td>
                            <td class="py-2.5 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button"
                                            @click="openEdit(@js(route($routePrefix.'.update', $cat)), @js([
                                                'code' => $cat->code,
                                                'name' => $cat->name,
                                                'sku_prefix' => $cat->sku_prefix ?? '',
                                                'description' => $cat->description ?? '',
                                            ]))"
                                            class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200">
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route($routePrefix.'.toggle', $cat) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">
                                            {{ $cat->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-slate-500">Belum ada kategori barang pada {{ $scope->label() }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Modal Edit Kategori --}}
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
        <div @click.outside="showEditModal = false" class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-5 shadow-xl dark:border-slate-800 dark:bg-slate-900">
            <h3 class="mb-4 text-sm font-semibold text-slate-900 dark:text-white">Edit Kategori Barang</h3>
            <form method="POST" :action="editUrl" class="space-y-3">
                @csrf
                @method('PUT')
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Kode *</label>
                    <input type="text" name="code" x-model="editForm.code" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Nama *</label>
                    <input type="text" name="name" x-model="editForm.name" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Prefix SKU</label>
                    <input type="text" name="sku_prefix" x-model="editForm.sku_prefix" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono uppercase text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700 dark:text-slate-300">Deskripsi</label>
                    <input type="text" name="description" x-model="editForm.description" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-300">Batal</button>
                    <button type="submit" class="rounded-lg bg-sky-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-sky-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
