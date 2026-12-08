@extends('layouts.app')

@section('title', 'Staf & Praktisi Unit — Manager Organisasi')
@section('page_title', 'Penugasan Staf & Praktisi Unit Kelolaan')

@section('content')
<div x-data="{ assignOpen: false }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <x-ui.card title="Daftar Praktisi & Staf Unit (PractitionerRole)" subtitle="Penugasan tenaga kesehatan dan layanan medis pada organisasi kelolaan Anda">
        <x-slot:actions>
            @if ($organizations->isNotEmpty())
                <x-ui.button variant="primary" @click="assignOpen = true">+ Tugaskan Praktisi ke Unit</x-ui.button>
            @endif
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Praktisi</th>
                        <th class="px-4 py-3">Organisasi</th>
                        <th class="px-4 py-3">Layanan Medis</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($staffRoles as $sr)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $sr->practitioner?->full_name ?? '-' }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $sr->practitioner?->profession?->name ?? $sr->practitioner?->specialty ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs">{{ $sr->organization?->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs">{{ $sr->healthcareService?->name ?? '-' }}</td>
                            <td class="px-4 py-3">
                                <x-ui.badge :variant="$sr->is_active ? 'verified' : 'neutral'">{{ $sr->is_active ? 'AKTIF' : 'NONAKTIF' }}</x-ui.badge>
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <form method="POST" action="{{ route('org_manager.staff.toggle', $sr) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="cursor-pointer rounded-lg border border-amber-300 px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-500/40 dark:text-amber-300">
                                        {{ $sr->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-xs text-slate-400">Belum ada penugasan praktisi di unit kelolaan Anda.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    @if ($organizations->isNotEmpty())
        <x-ui.drawer name="assignOpen" title="Tugaskan Praktisi ke Unit" subtitle="Menautkan praktisi ke organisasi & layanan kesehatan yang Anda kelola">
            <form method="POST" action="{{ route('org_manager.staff.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Organisasi</label>
                    <select name="organization_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->code }} — {{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Praktisi / Staf Klinis</label>
                    <select name="practitioner_id" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        @foreach ($practitioners as $p)
                            <option value="{{ $p->id }}">{{ $p->full_name }} ({{ $p->profession?->name ?? 'PPA' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Layanan Kesehatan (Opsional)</label>
                    <select name="healthcare_service_id" class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                        <option value="">-- Umum / Semua Layanan Unit --</option>
                        @foreach ($services as $svc)
                            <option value="{{ $svc->id }}">{{ $svc->code }} — {{ $svc->name }}</option>
                        @endforeach
                    </select>
                </div>
                <x-ui.button type="submit" variant="primary" class="w-full">Simpan Penugasan Staf</x-ui.button>
            </form>
        </x-ui.drawer>
    @endif
</div>
@endsection
