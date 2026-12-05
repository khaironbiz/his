@extends('layouts.app')

@section('title', 'Role & Hak Akses')
@section('page_title', 'IAM — Role & Hak Akses (RBAC)')

@section('content')
<div class="w-full space-y-5">
    <x-ui.card title="Matriks Role & Permission RS" subtitle="Role bersifat tenant-scoped; permission bersifat global (`module.resource.action`)">
        <x-slot:actions>
            <a href="{{ route('admin.iam.users.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kembali ke Pengguna
            </a>
        </x-slot:actions>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($roles as $role)
                <div class="rounded-xl border border-slate-200/80 p-4 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ $role->name }}</h3>
                            <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $role->code }}</p>
                        </div>
                        <x-ui.badge variant="neutral">{{ $role->permissions->count() }} izin</x-ui.badge>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach ($role->permissions as $perm)
                            <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $perm->name }}</span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </x-ui.card>
</div>
@endsection
