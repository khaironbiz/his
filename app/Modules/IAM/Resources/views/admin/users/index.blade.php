@extends('layouts.app')

@section('title', 'Manajemen Pengguna')
@section('page_title', 'IAM — Manajemen Pengguna & Role Staf RS')

@section('content')
@php
    $currentUserId = auth()->id();
    $oldFormMode = old('_form_mode', '');
    $oldRoleIds = is_array(old('role_ids')) ? array_values(old('role_ids')) : [];
    $usagePercent = $stats['max_users'] !== null && $stats['max_users'] > 0
        ? min(100, (int) round(($stats['active_users'] / $stats['max_users']) * 100))
        : null;
@endphp

<div
    x-data="{
        createUserOpen: {{ $errors->any() && $oldFormMode === 'create_user' ? 'true' : 'false' }},
    }"
    @keydown.escape.window="createUserOpen = false"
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

    @if (session('provisioned_totp'))
        @php $prov = session('provisioned_totp'); @endphp
        <x-ui.alert-clinical level="info" title="Kredensial Google Authenticator — {{ $prov['username'] }} (Tampil Sekali)">
            <p class="mt-1">Secret Base32: <span class="select-all font-mono font-semibold">{{ $prov['secret'] }}</span></p>
            <p class="mt-1">Recovery Codes: <span class="font-mono">{{ implode(', ', $prov['recovery_codes']) }}</span></p>
        </x-ui.alert-clinical>
    @endif

    {{-- Ringkasan KPI & Kuota Lisensi --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Akun Aktif / Kuota Lisensi</p>
                @if ($stats['quota_full'])
                    <x-ui.badge variant="critical">Penuh</x-ui.badge>
                @elseif ($stats['max_users'] !== null)
                    <x-ui.badge variant="verified">Sisa {{ $stats['remaining_seats'] }}</x-ui.badge>
                @endif
            </div>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">
                {{ $stats['active_users'] }}@if ($stats['max_users'] !== null)<span class="text-base font-medium text-slate-400"> / {{ $stats['max_users'] }}</span>@endif
            </p>
            @if ($usagePercent !== null)
                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                    <div
                        class="h-full rounded-full {{ $usagePercent >= 100 ? 'bg-rose-500' : ($usagePercent >= 85 ? 'bg-amber-500' : 'bg-emerald-500') }}"
                        style="width: {{ $usagePercent }}%"
                    ></div>
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Akun Nonaktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-700 dark:text-slate-200">{{ $stats['inactive_users'] }}</p>
            <p class="mt-1 text-xs text-slate-400">Tidak menghitung seat lisensi</p>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Belum Konfirmasi TOTP</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-amber-600 dark:text-amber-400">{{ $stats['totp_pending'] }}</p>
            <p class="mt-1 text-xs text-slate-400">Menunggu aktivasi Google Auth</p>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Akun Terkunci</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-rose-600 dark:text-rose-400">{{ $stats['locked_users'] }}</p>
            <p class="mt-1 text-xs text-slate-400">Lockout percobaan login gagal</p>
        </div>
    </div>

    <x-ui.card title="Daftar Akun Staf RS" subtitle="Seluruh akun terisolasi per tenant (RLS), wajib 3-Faktor (Username + PIN + Google Authenticator), dan bebas hard-delete demi integritas RME">
        <x-slot:actions>
            <a href="{{ route('admin.iam.roles.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                Role &amp; Izin RBAC
            </a>
            <x-ui.button variant="primary" @click="createUserOpen = true">+ Tambah Staf</x-ui.button>
        </x-slot:actions>

        {{-- Filter & Pencarian --}}
        <form method="GET" action="{{ route('admin.iam.users.index') }}" class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-12">
            <div class="md:col-span-5">
                <input
                    type="text"
                    name="q"
                    value="{{ $filters['q'] }}"
                    placeholder="Cari nama, username, atau email..."
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
            </div>
            <div class="md:col-span-3">
                <select
                    name="role_id"
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                    <option value="">Semua Role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected($filters['role_id'] === $role->id)>
                            {{ $role->name }} ({{ $role->code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <select
                    name="status"
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
                    <option value="">Semua Status</option>
                    <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Nonaktif</option>
                    <option value="locked" @selected($filters['status'] === 'locked')>Terkunci</option>
                    <option value="totp_pending" @selected($filters['status'] === 'totp_pending')>Belum Konfirmasi TOTP</option>
                </select>
            </div>
            <div class="flex items-center gap-2 md:col-span-2">
                <x-ui.button type="submit" variant="secondary" class="min-h-[40px] flex-1 px-3 py-1.5 text-xs">Filter</x-ui.button>
                @if ($filters['q'] !== '' || $filters['role_id'] !== '' || $filters['status'] !== '')
                    <a href="{{ route('admin.iam.users.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-3 pr-4">Nama Staf</th>
                        <th class="px-4 py-3">Username</th>
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">PPA / Profesi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">TOTP</th>
                        <th class="py-3 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($users as $staff)
                        @php
                            $isSelf = $currentUserId === $staff->id;
                            $linkedPractitioner = $practitionersByUserId[$staff->id] ?? null;
                        @endphp
                        <tr class="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40 {{ $staff->is_active ? '' : 'bg-slate-50/70 opacity-75 dark:bg-slate-900/40' }}">
                            <td class="whitespace-nowrap py-3.5 pr-4">
                                <div class="flex items-center gap-2">
                                    <a
                                        href="{{ route('admin.iam.users.show', $staff) }}"
                                        class="font-medium text-slate-900 hover:text-sky-600 dark:text-white dark:hover:text-cyan-400"
                                    >
                                        {{ $staff->name }}
                                    </a>
                                    @if ($isSelf)
                                        <span class="rounded-md bg-sky-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">Anda</span>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 font-mono text-xs text-slate-600 dark:text-slate-300">
                                {{ $staff->username }}
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @forelse ($staff->roles as $role)
                                        <x-ui.badge variant="{{ $role->code === 'admin' ? 'warning' : 'primary' }}">{{ $role->name }}</x-ui.badge>
                                    @empty
                                        <span class="text-xs italic text-slate-400">Belum ada role</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if ($linkedPractitioner !== null)
                                    <span
                                        title="Akun terhubung ke Master Tenaga Medis (Read-Only)"
                                        class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-cyan-50 px-2 py-0.5 text-xs font-medium text-cyan-800 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300"
                                    >
                                        <span>PPA: {{ $linkedPractitioner['profession_name'] ?? 'Practitioner' }}</span>
                                        @if (! empty($linkedPractitioner['specialty']))
                                            <span class="text-cyan-600/80 dark:text-cyan-400/80">• {{ $linkedPractitioner['specialty'] }}</span>
                                        @endif
                                    </span>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if ($staff->isLocked())
                                    <x-ui.badge variant="critical">Terkunci</x-ui.badge>
                                @elseif ($staff->is_active)
                                    <x-ui.badge variant="verified">Aktif</x-ui.badge>
                                @else
                                    <x-ui.badge variant="neutral">Nonaktif</x-ui.badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5">
                                @if ($staff->hasConfirmedTotp())
                                    <x-ui.badge variant="verified">Aktif</x-ui.badge>
                                @else
                                    <x-ui.badge variant="warning">Belum Konfirmasi</x-ui.badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap py-3.5 pl-4 text-right">
                                <a
                                    href="{{ route('admin.iam.users.show', $staff) }}"
                                    class="inline-flex items-center gap-1 rounded-lg border border-sky-300 bg-sky-50/70 px-3 py-1.5 text-xs font-medium text-sky-700 hover:bg-sky-100 dark:border-sky-500/40 dark:bg-sky-500/10 dark:text-sky-300 dark:hover:bg-sky-500/20"
                                >
                                    Kelola
                                    <span aria-hidden="true">→</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-xs text-slate-500">Tidak ada akun staf yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="mt-4 border-t border-slate-200/70 pt-4 dark:border-slate-800">
                {{ $users->links() }}
            </div>
        @endif
    </x-ui.card>

    {{-- Drawer: Tambah Akun Staf RS --}}
    <x-ui.drawer name="createUserOpen" title="Tambah Akun Staf RS">
        @if ($errors->any() && $oldFormMode === 'create_user')
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('admin.iam.users.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_form_mode" value="create_user">
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lengkap</label>
                <input name="name" value="{{ $oldFormMode === 'create_user' ? old('name') : '' }}" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Email</label>
                <input name="email" type="email" value="{{ $oldFormMode === 'create_user' ? old('email') : '' }}" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Username</label>
                <input name="username" value="{{ $oldFormMode === 'create_user' ? old('username') : '' }}" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">PIN Awal (Min. 6 Digit, Non-Pola Lemah)</label>
                <input name="pin" type="password" inputmode="numeric" required class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Role Akses</label>
                <div class="mt-2 max-h-56 space-y-2 overflow-y-auto rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                    @foreach ($roles as $role)
                        <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                            <input
                                type="checkbox"
                                name="role_ids[]"
                                value="{{ $role->id }}"
                                @checked($oldFormMode === 'create_user' && in_array($role->id, $oldRoleIds, true))
                                class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                            >
                            <span>
                                {{ $role->name }}
                                <span class="font-mono text-xs text-slate-400">({{ $role->code }})</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>
            <x-ui.button type="submit" variant="primary" class="w-full">Simpan &amp; Generate TOTP</x-ui.button>
        </form>
    </x-ui.drawer>
</div>
@endsection
