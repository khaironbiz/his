@extends('layouts.app')

@section('title', 'Manajemen Pengguna')
@section('page_title', 'IAM — Manajemen Pengguna RS')

@section('content')
<div x-data="{ createUserOpen: {{ $errors->any() ? 'true' : 'false' }} }" class="w-full space-y-5">
    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if (session('provisioned_totp'))
        @php $prov = session('provisioned_totp'); @endphp
        <x-ui.alert-clinical level="info" title="Kredensial Google Authenticator — {{ $prov['username'] }} (Tampil Sekali)">
            <p class="mt-1">Secret Base32: <span class="select-all font-mono font-semibold">{{ $prov['secret'] }}</span></p>
            <p class="mt-1">Recovery Codes: <span class="font-mono">{{ implode(', ', $prov['recovery_codes']) }}</span></p>
        </x-ui.alert-clinical>
    @endif

    <x-ui.card title="Daftar Akun Staf RS" subtitle="Seluruh akun terisolasi per tenant dan wajib menggunakan Username + PIN + Google Authenticator">
        <x-slot:actions>
            <a href="{{ route('admin.master.organizations.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                Organisasi FHIR
            </a>
            <a href="{{ route('admin.iam.roles.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                Lihat Role &amp; Izin
            </a>
            <x-ui.button variant="primary" @click="createUserOpen = true">+ Tambah Staf</x-ui.button>
        </x-slot:actions>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Nama &amp; Username</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Status Auth</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($users as $staff)
                        <tr>
                            <td class="py-3 pr-4">
                                <p class="font-medium text-slate-900 dark:text-white">{{ $staff->name }}</p>
                                <p class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ $staff->username }} • {{ $staff->email }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($staff->roles as $role)
                                        <x-ui.badge variant="primary">{{ $role->name }}</x-ui.badge>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                @if ($staff->isLocked())
                                    <x-ui.badge variant="critical">Terkunci</x-ui.badge>
                                @elseif ($staff->hasConfirmedTotp())
                                    <x-ui.badge variant="verified">TOTP Aktif</x-ui.badge>
                                @else
                                    <x-ui.badge variant="warning">Belum Konfirmasi TOTP</x-ui.badge>
                                @endif
                            </td>
                            <td class="py-3 pl-4 text-right">
                                <form method="POST" action="{{ route('admin.iam.users.reset-totp', $staff) }}" class="inline">
                                    @csrf
                                    <x-ui.button type="submit" variant="secondary" class="min-h-[34px] px-3 py-1 text-xs">
                                        Reset TOTP / Unlock
                                    </x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-6 text-center text-xs text-slate-500">Belum ada akun staf.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.drawer name="createUserOpen" title="Tambah Akun Staf RS">
        @if ($errors->any())
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.iam.users.store') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lengkap</label>
                <input name="name" value="{{ old('name') }}" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Email</label>
                <input name="email" type="email" value="{{ old('email') }}" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Username</label>
                <input name="username" value="{{ old('username') }}" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">PIN Awal (Min. 6 Digit, Non-Pola Lemah)</label>
                <input name="pin" type="password" inputmode="numeric" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Role Akses</label>
                <div class="mt-2 space-y-2">
                    @foreach ($roles as $role)
                        <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                            <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                            <span>{{ $role->name }} <span class="font-mono text-xs text-slate-400">({{ $role->code }})</span></span>
                        </label>
                    @endforeach
                </div>
            </div>
            <x-ui.button type="submit" variant="primary" class="w-full">Simpan &amp; Generate TOTP</x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
