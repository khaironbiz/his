@extends('layouts.app')

@section('title', 'Kelola Organisasi — Manager Unit')
@section('page_title', 'Workspace Manager Organisasi & Sub-Unit')

@section('content')
<div x-data="{ createOpen: false }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Ringkasan Penugasan Aktif --}}
    <x-ui.card title="Penugasan Struktural Anda" subtitle="Daftar unit organisasi yang secara langsung Anda kelola beserta cakupan delegasi aktif">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
            @forelse ($assignments as $assignment)
                <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $assignment->organization?->name ?? '-' }}</p>
                            <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $assignment->organization?->code ?? '-' }}</p>
                        </div>
                        @if ($assignment->is_primary)
                            <x-ui.badge variant="verified">UTAMA</x-ui.badge>
                        @endif
                    </div>
                    <p class="mt-2 text-xs font-medium text-slate-700 dark:text-slate-300">{{ $assignment->displayTitle() }}</p>
                    <p class="mt-1 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                        Periode: {{ $assignment->effective_from?->format('Y-m-d') ?? '∞' }} s/d {{ $assignment->effective_to?->format('Y-m-d') ?? '∞' }}
                    </p>
                    <div class="mt-2.5 flex flex-wrap gap-1">
                        @if ($assignment->can_manage_sub_orgs)<x-ui.badge variant="primary">Sub-Org</x-ui.badge>@endif
                        @if ($assignment->can_manage_locations)<x-ui.badge variant="primary">Lokasi/Bed</x-ui.badge>@endif
                        @if ($assignment->can_manage_schedules)<x-ui.badge variant="primary">Jadwal</x-ui.badge>@endif
                        @if ($assignment->can_manage_staff)<x-ui.badge variant="primary">Staf</x-ui.badge>@endif
                        @if ($assignment->can_approve_pr)<x-ui.badge variant="warn">Approve PR</x-ui.badge>@endif
                    </div>
                </div>
            @empty
                <p class="col-span-full py-4 text-center text-xs text-slate-400">
                    Anda belum memiliki penugasan aktif sebagai Manager Organisasi.
                </p>
            @endforelse
        </div>
    </x-ui.card>

    {{-- Daftar Seluruh Organisasi & Sub-Unit dalam Cakupan --}}
    <x-ui.card title="Organisasi & Sub-Unit dalam Cakupan Kelola" subtitle="Termasuk seluruh sub-organisasi turunan di bawah unit yang Anda pimpin">
        <x-slot:actions>
            @if ($subOrgManagedIds !== [])
                <x-ui.button variant="primary" @click="createOpen = true">+ Tambah Sub-Organisasi</x-ui.button>
            @endif
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Kode &amp; Nama Unit</th>
                        <th class="px-4 py-3">Induk (partOf)</th>
                        <th class="px-4 py-3 text-right">Sub-Unit</th>
                        <th class="px-4 py-3 text-right">Lokasi/Bed</th>
                        <th class="px-4 py-3 text-right">Staf Unit</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($organizations as $org)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $org->name }}</p>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $org->code }} • {{ $org->type_code->display() }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">{{ $org->parent?->name ?? 'Root / Tenant RS' }}</td>
                            <td class="px-4 py-3 text-right font-mono text-xs tabular-nums">{{ $org->children_count }}</td>
                            <td class="px-4 py-3 text-right font-mono text-xs tabular-nums">{{ $org->locations_count }}</td>
                            <td class="px-4 py-3 text-right font-mono text-xs tabular-nums">{{ $org->practitioner_roles_count }}</td>
                            <td class="py-3 pl-4 text-right">
                                <a href="{{ route('org_manager.organizations.show', $org) }}" class="rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10">
                                    Kelola Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-xs text-slate-400">Belum ada organisasi dalam cakupan kelola Anda.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    @if ($subOrgManagedIds !== [])
        <x-ui.drawer name="createOpen" title="Tambah Sub-Organisasi" subtitle="Membuat unit turunan di bawah organisasi yang Anda kelola">
            <form method="POST" action="{{ route('org_manager.organizations.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Induk Organisasi</label>
                    <select name="parent_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($organizations->whereIn('id', $subOrgManagedIds) as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Unit</label>
                        <input name="code" required placeholder="SUB-UNIT-01" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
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
                    <input name="name" required placeholder="Ruang Rawat Melati" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                </div>
                <input type="hidden" name="is_active" value="1">
                <x-ui.button type="submit" variant="primary" class="w-full">Simpan Sub-Organisasi</x-ui.button>
            </form>
        </x-ui.drawer>
    @endif
</div>
@endsection
