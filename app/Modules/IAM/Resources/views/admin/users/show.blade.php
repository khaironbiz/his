@extends('layouts.app')

@section('title', 'Kelola Staf — ' . $staff->name)
@section('page_title', 'IAM — Kelola Akun Staf RS')

@section('content')
@php
    $isSelf = auth()->id() === $staff->id;
    $oldFormMode = old('_form_mode', '');
    $currentRoleIds = $staff->roles->pluck('id')->values()->all();
    $initialRoleIds = $oldFormMode === 'sync_roles' && is_array(old('role_ids'))
        ? array_values(old('role_ids'))
        : $currentRoleIds;
@endphp

<div
    x-data="{
        editProfileOpen: {{ $errors->any() && $oldFormMode === 'edit_user' ? 'true' : 'false' }},
        resetPinOpen: {{ $errors->any() && $oldFormMode === 'reset_pin' ? 'true' : 'false' }},
        roleSearch: '',
        selectedRoleIds: @js($initialRoleIds),

        toggleRole(roleId) {
            if (this.selectedRoleIds.includes(roleId)) {
                this.selectedRoleIds = this.selectedRoleIds.filter((id) => id !== roleId);
            } else {
                this.selectedRoleIds = [...this.selectedRoleIds, roleId];
            }
        },

        matchesRoleSearch(text) {
            const q = this.roleSearch.trim().toLowerCase();
            return q === '' || text.toLowerCase().includes(q);
        },
    }"
    @keydown.escape.window="editProfileOpen = false; resetPinOpen = false"
    class="w-full space-y-5"
>
    {{-- Breadcrumb --}}
    <nav class="flex flex-wrap items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route('admin.iam.users.index') }}" class="font-medium text-sky-600 hover:underline dark:text-cyan-400">
            Manajemen Pengguna
        </a>
        <span>/</span>
        <span class="font-semibold text-slate-900 dark:text-white">{{ $staff->name }}</span>
    </nav>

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

    {{-- Ringkasan Identitas & Status Akun --}}
    <x-ui.card :title="$staff->name . ($isSelf ? ' (Akun Anda)' : '')" :subtitle="'@' . $staff->username . ' • ' . $staff->email">
        <x-slot:actions>
            <a href="{{ route('admin.iam.users.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                ← Kembali ke Daftar
            </a>
            <button
                type="button"
                @click="editProfileOpen = true"
                class="cursor-pointer rounded-xl border border-sky-300 bg-sky-50/70 px-3 py-2 text-xs font-medium text-sky-700 hover:bg-sky-100 dark:border-sky-500/40 dark:bg-sky-500/10 dark:text-sky-300 dark:hover:bg-sky-500/20"
            >
                Edit Profil
            </button>
            <button
                type="button"
                @click="resetPinOpen = true"
                class="cursor-pointer rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
            >
                Reset PIN
            </button>
        </x-slot:actions>

        <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-500 dark:text-slate-400">Status Akun</dt>
                <dd class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    @if ($staff->is_active)
                        <x-ui.badge variant="verified">Aktif</x-ui.badge>
                    @else
                        <x-ui.badge variant="neutral">Nonaktif</x-ui.badge>
                    @endif
                    @if ($staff->isLocked())
                        <x-ui.badge variant="critical">Terkunci</x-ui.badge>
                    @endif
                </dd>
            </div>

            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-500 dark:text-slate-400">Google Authenticator (TOTP)</dt>
                <dd class="mt-1.5">
                    @if ($staff->hasConfirmedTotp())
                        <x-ui.badge variant="verified">TOTP Aktif</x-ui.badge>
                    @else
                        <x-ui.badge variant="warning">Belum Konfirmasi TOTP</x-ui.badge>
                    @endif
                </dd>
            </div>

            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-500 dark:text-slate-400">Login Terakhir</dt>
                <dd class="mt-1.5 font-mono text-xs font-medium tabular-nums text-slate-800 dark:text-slate-200">
                    {{ $staff->last_login_at ? $staff->last_login_at->format('d/m/Y H:i') : 'Belum pernah' }}
                </dd>
            </div>

            <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                <dt class="text-xs text-slate-500 dark:text-slate-400">Keterkaitan PPA (Read-Only)</dt>
                <dd class="mt-1.5">
                    @if ($linkedPractitioner !== null)
                        <span class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-cyan-50 px-2 py-0.5 text-xs font-medium text-cyan-800 dark:border-cyan-500/30 dark:bg-cyan-500/10 dark:text-cyan-300">
                            <span>PPA: {{ $linkedPractitioner['profession_name'] ?? 'Practitioner' }}</span>
                            @if (! empty($linkedPractitioner['specialty']))
                                <span class="text-cyan-600/80 dark:text-cyan-400/80">• {{ $linkedPractitioner['specialty'] }}</span>
                            @endif
                        </span>
                    @else
                        <span class="text-xs text-slate-400">Tidak terhubung ke Master PPA</span>
                    @endif
                </dd>
            </div>
        </dl>
    </x-ui.card>

    {{-- Grid Aksi Admin --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        {{-- Kolom Kiri: Kelola Role --}}
        <div class="lg:col-span-7">
            <x-ui.card title="Kelola Role Staf" subtitle="Penugasan multi-role pada master.user_roles secara atomik">
                <form method="POST" action="{{ route('admin.iam.users.roles.sync', $staff) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_form_mode" value="sync_roles">

                    @if ($isSelf)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
                            Anda sedang mengubah role akun Anda sendiri. Role <span class="font-mono font-semibold">admin</span> tidak dapat dicabut dari akun sendiri.
                        </div>
                    @endif

                    <div>
                        <input
                            type="text"
                            x-model="roleSearch"
                            placeholder="Cari nama atau kode role..."
                            class="block min-h-[38px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder:text-slate-400 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>

                    <div class="max-h-96 space-y-2 overflow-y-auto pr-1">
                        @foreach ($roles as $role)
                            <label
                                x-show="matchesRoleSearch(@js($role->name . ' ' . $role->code . ' ' . ($role->description ?? '')))"
                                class="flex cursor-pointer items-start justify-between gap-3 rounded-xl border border-slate-200 p-3 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                            >
                                <div class="flex items-start gap-2.5">
                                    <input
                                        type="checkbox"
                                        name="role_ids[]"
                                        value="{{ $role->id }}"
                                        :checked="selectedRoleIds.includes(@js($role->id))"
                                        @change="toggleRole(@js($role->id))"
                                        class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                                    >
                                    <div>
                                        <p class="text-sm font-medium text-slate-900 dark:text-white">
                                            {{ $role->name }}
                                            <span class="font-mono text-xs text-slate-400">({{ $role->code }})</span>
                                        </p>
                                        @if ($role->description)
                                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ $role->description }}</p>
                                        @endif
                                    </div>
                                </div>
                                @if ($role->is_system)
                                    <x-ui.badge variant="neutral">System</x-ui.badge>
                                @endif
                            </label>
                        @endforeach
                    </div>

                    <div class="flex items-center justify-between border-t border-slate-200 pt-3 dark:border-slate-800">
                        <span class="text-xs text-slate-500 dark:text-slate-400">
                            Role dipilih: <strong class="font-mono tabular-nums text-slate-900 dark:text-white" x-text="selectedRoleIds.length"></strong>
                        </span>
                        <x-ui.button type="submit" variant="primary" ::disabled="selectedRoleIds.length === 0">Simpan Role</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        {{-- Kolom Kanan: Keamanan & Status Akun --}}
        <div class="lg:col-span-5">
            <x-ui.card title="Keamanan & Status Akun" subtitle="Aksi administratif terkait profil, PIN, lockout, Google Authenticator, dan aktivasi akun">
                <div class="space-y-4">
                    {{-- Unlock Akun --}}
                    @if ($staff->isLocked())
                        <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-4 dark:border-rose-500/30 dark:bg-rose-500/10">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-rose-800 dark:text-rose-200">Akun Sedang Terkunci</p>
                                    <p class="mt-0.5 text-xs text-rose-700/80 dark:text-rose-300/80">
                                        Buka kunci akun akibat percobaan login gagal tanpa mereset secret Google Authenticator.
                                    </p>
                                </div>
                                <form method="POST" action="{{ route('admin.iam.users.unlock', $staff) }}" class="shrink-0">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="w-full cursor-pointer rounded-xl border border-emerald-300 bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 dark:border-emerald-500/40"
                                    >
                                        Unlock Akun
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif

                    {{-- Trigger Modal Edit Profil --}}
                    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">Profil Akun Staf</p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Perbarui nama lengkap, email, atau username login staf.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="editProfileOpen = true"
                            class="shrink-0 cursor-pointer rounded-xl border border-sky-300 bg-sky-50 px-3.5 py-2 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-sky-500/40 dark:bg-sky-500/10 dark:text-sky-300 dark:hover:bg-sky-500/20"
                        >
                            Edit Profil
                        </button>
                    </div>

                    {{-- Trigger Modal Reset PIN --}}
                    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">Reset PIN Login</p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Atur ulang PIN 6–12 digit (non-pola lemah) dan bersihkan lockout.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="resetPinOpen = true"
                            class="shrink-0 cursor-pointer rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                        >
                            Reset PIN
                        </button>
                    </div>

                    {{-- Reset TOTP --}}
                    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">Reset Google Authenticator (TOTP)</p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                Secret lama akan hangus dan kredensial TOTP baru hanya ditampilkan sekali.
                            </p>
                        </div>
                        <form
                            method="POST"
                            action="{{ route('admin.iam.users.reset-totp', $staff) }}"
                            class="shrink-0"
                            onsubmit="return confirm('Reset Google Authenticator TOTP untuk {{ $staff->username }}? Secret lama tidak akan berlaku lagi.')"
                        >
                            @csrf
                            <button
                                type="submit"
                                class="w-full cursor-pointer rounded-xl border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
                            >
                                Reset TOTP
                            </button>
                        </form>
                    </div>

                    {{-- Toggle Status Aktif / Nonaktif --}}
                    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                        <div>
                            <p class="text-sm font-semibold text-slate-900 dark:text-white">
                                {{ $staff->is_active ? 'Nonaktifkan Akun' : 'Aktifkan Kembali Akun' }}
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                @if ($isSelf)
                                    Anda tidak dapat menonaktifkan akun Anda sendiri.
                                @elseif ($staff->is_active)
                                    Sesi aktif staf akan langsung diputus dan seat lisensi akan dibebaskan.
                                @else
                                    Aktivasi kembali memerlukan kuota seat lisensi aktif yang tersedia.
                                @endif
                            </p>
                        </div>
                        <form
                            method="POST"
                            action="{{ route('admin.iam.users.toggle-status', $staff) }}"
                            class="shrink-0"
                            onsubmit="return confirm('{{ $staff->is_active ? 'Nonaktifkan akun ' . $staff->username . '? User akan langsung keluar dari sesi aktif.' : 'Aktifkan kembali akun ' . $staff->username . '?' }}')"
                        >
                            @csrf
                            @method('PATCH')
                            <button
                                type="submit"
                                @disabled($isSelf)
                                class="w-full rounded-xl border px-3.5 py-2 text-xs font-semibold {{ $isSelf ? 'cursor-not-allowed border-slate-200 text-slate-400 dark:border-slate-800 dark:text-slate-600' : ($staff->is_active ? 'cursor-pointer border-rose-300 bg-rose-50 text-rose-700 hover:bg-rose-100 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-300 dark:hover:bg-rose-500/20' : 'cursor-pointer border-emerald-300 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-300 dark:hover:bg-emerald-500/20') }}"
                            >
                                {{ $staff->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>
                    </div>
                </div>
            </x-ui.card>
        </div>
    </div>

    {{-- Modal: Edit Profil Akun Staf --}}
    <div
        x-show="editProfileOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
    >
        <div
            @click.outside="editProfileOpen = false"
            class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
                <div>
                    <h3 class="text-base font-semibold text-slate-900 dark:text-white">Edit Profil Akun Staf</h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ $staff->name }} (<span class="font-mono">{{ $staff->username }}</span>)
                    </p>
                </div>
                <button
                    type="button"
                    @click="editProfileOpen = false"
                    class="cursor-pointer rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    aria-label="Tutup modal edit profil"
                >
                    ✕
                </button>
            </div>

            @if ($errors->any() && $oldFormMode === 'edit_user')
                <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('admin.iam.users.update', $staff) }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="_form_mode" value="edit_user">

                <div>
                    <label for="modal-staff-name" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Lengkap</label>
                    <input
                        id="modal-staff-name"
                        name="name"
                        type="text"
                        value="{{ $oldFormMode === 'edit_user' ? old('name', $staff->name) : $staff->name }}"
                        required
                        class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div>
                    <label for="modal-staff-email" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Email</label>
                    <input
                        id="modal-staff-email"
                        name="email"
                        type="email"
                        value="{{ $oldFormMode === 'edit_user' ? old('email', $staff->email) : $staff->email }}"
                        required
                        class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div>
                    <label for="modal-staff-username" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Username</label>
                    <input
                        id="modal-staff-username"
                        name="username"
                        type="text"
                        value="{{ $oldFormMode === 'edit_user' ? old('username', $staff->username) : $staff->username }}"
                        required
                        class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="editProfileOpen = false">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary">Simpan Perubahan Profil</x-ui.button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Reset PIN Login --}}
    <div
        x-show="resetPinOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
    >
        <div
            @click.outside="resetPinOpen = false"
            class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
        >
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
                <div>
                    <h3 class="text-base font-semibold text-slate-900 dark:text-white">Reset PIN Login</h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        {{ $staff->name }} (<span class="font-mono">{{ $staff->username }}</span>)
                    </p>
                </div>
                <button
                    type="button"
                    @click="resetPinOpen = false"
                    class="cursor-pointer rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    aria-label="Tutup modal reset PIN"
                >
                    ✕
                </button>
            </div>

            @if ($errors->any() && $oldFormMode === 'reset_pin')
                <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('admin.iam.users.reset-pin', $staff) }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="_form_mode" value="reset_pin">

                <div>
                    <label for="modal-pin-new" class="block text-xs font-medium text-slate-700 dark:text-slate-300">PIN Baru (6–12 Digit, Non-Pola Lemah)</label>
                    <input
                        id="modal-pin-new"
                        name="pin"
                        type="password"
                        inputmode="numeric"
                        required
                        class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div>
                    <label for="modal-pin-confirm" class="block text-xs font-medium text-slate-700 dark:text-slate-300">Konfirmasi PIN Baru</label>
                    <input
                        id="modal-pin-confirm"
                        name="pin_confirmation"
                        type="password"
                        inputmode="numeric"
                        required
                        class="mt-1 block min-h-[42px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="resetPinOpen = false">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary">Simpan PIN Baru</x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
