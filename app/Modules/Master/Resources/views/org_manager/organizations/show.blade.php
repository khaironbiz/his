@extends('layouts.app')

@section('title', 'Detail Unit — ' . $organization->name)
@section('page_title', 'Detail Organisasi Kelolaan — ' . $organization->name)

@section('content')
<div x-data="{ childOpen: false }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card :title="$organization->name" :subtitle="'Kode: ' . $organization->code . ' • ' . $organization->type_code->display()">
        <x-slot:actions>
            <a href="{{ route('org_manager.organizations.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kembali
            </a>
            @if ($canManageSubOrgs)
                <x-ui.button variant="primary" @click="childOpen = true">+ Tambah Sub-Organisasi</x-ui.button>
            @endif
        </x-slot:actions>

        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Induk Organisasi</dt>
                <dd class="mt-1 text-xs font-medium">{{ $organization->parent?->name ?? 'Root / Tenant RS' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Telepon / Email</dt>
                <dd class="mt-1 text-xs">{{ $organization->phone ?: '-' }} • {{ $organization->email ?: '-' }}</dd>
            </div>
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-400">Manager Aktif</dt>
                <dd class="mt-1 text-xs">
                    @forelse ($organization->activeManagers as $mgr)
                        <p>{{ $mgr->user?->name }} <span class="text-slate-400">({{ $mgr->displayTitle() }})</span></p>
                    @empty
                        <span class="text-slate-400">-</span>
                    @endforelse
                </dd>
            </div>
        </dl>
    </x-ui.card>

    <x-ui.card :title="'Sub-Organisasi (' . $organization->children->count() . ')'" subtitle="Unit turunan langsung di bawah organisasi ini">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3 text-right">Lokasi</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($organization->children as $child)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $child->name }}</p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $child->code }}</p>
                            </td>
                            <td class="px-4 py-3"><x-ui.badge variant="primary">{{ $child->type_code->display() }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-right font-mono text-xs tabular-nums">{{ $child->locations_count }}</td>
                            <td class="py-3 pl-4 text-right">
                                <a href="{{ route('org_manager.organizations.show', $child) }}" class="rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-xs text-slate-400">Belum ada sub-organisasi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    @if ($canManageSubOrgs)
        <x-ui.drawer open="childOpen" title="Tambah Sub-Organisasi" :subtitle="'Unit turunan di bawah ' . $organization->name">
            <form method="POST" action="{{ route('org_manager.organizations.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="parent_id" value="{{ $organization->id }}">
                <input type="hidden" name="is_active" value="1">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode</label>
                        <input name="code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe HL7 FHIR</label>
                        <select name="type_code" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                            @foreach ($types as $type)
                                <option value="{{ $type->value }}">{{ $type->value }} — {{ $type->display() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Sub-Organisasi</label>
                    <input name="name" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <x-ui.button type="submit" variant="primary" class="w-full">Simpan Sub-Organisasi</x-ui.button>
            </form>
        </x-ui.drawer>
    @endif
</div>
@endsection
