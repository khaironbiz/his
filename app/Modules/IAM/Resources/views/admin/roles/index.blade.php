@extends('layouts.app')

@section('title', 'Role & Hak Akses')
@section('page_title', 'IAM — Role, Permissions & Hak Akses (RBAC)')

@section('content')
@php
    $allPermissionIds = $allPermissionsGrouped->flatten(1)->pluck('id')->values()->all();
@endphp

<div
    x-data="{
        permModalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create_permission', 'edit_permission'], true) ? 'true' : 'false' }},
        permModalMode: '{{ old('_form_mode', 'create_permission') === 'edit_permission' ? 'edit' : 'create' }}',
        permAction: '{{ old('_form_action', route('admin.iam.permissions.store')) }}',
        permForm: {
            name: @js(old('name', '')),
            module: @js(old('module', $selectedModule)),
            description: @js(old('description', '')),
        },

        syncModalOpen: false,
        syncAction: '',
        syncRoleName: '',
        syncRoleCode: '',
        syncSearch: '',
        selectedPermissionIds: [],
        allPermissionIds: @js($allPermissionIds),

        openCreatePermission() {
            this.permModalMode = 'create';
            this.permAction = '{{ route('admin.iam.permissions.store') }}';
            this.permForm = { name: '', module: '{{ $selectedModule }}', description: '' };
            this.permModalOpen = true;
        },

        openEditPermission(perm, updateUrl) {
            this.permModalMode = 'edit';
            this.permAction = updateUrl;
            this.permForm = {
                name: perm.name ?? '',
                module: perm.module ?? '',
                description: perm.description ?? '',
            };
            this.permModalOpen = true;
        },

        syncModuleFromName() {
            if (! this.permForm.module && this.permForm.name.includes('.')) {
                this.permForm.module = this.permForm.name.split('.')[0].toLowerCase().trim();
            }
        },

        openSyncModal(roleName, roleCode, syncUrl, currentIds) {
            this.syncRoleName = roleName;
            this.syncRoleCode = roleCode;
            this.syncAction = syncUrl;
            this.syncSearch = '';
            this.selectedPermissionIds = [...currentIds];
            this.syncModalOpen = true;
        },

        togglePermission(id) {
            if (this.selectedPermissionIds.includes(id)) {
                this.selectedPermissionIds = this.selectedPermissionIds.filter((item) => item !== id);
            } else {
                this.selectedPermissionIds = [...this.selectedPermissionIds, id];
            }
        },

        selectModulePermissions(ids) {
            const set = new Set([...this.selectedPermissionIds, ...ids]);
            this.selectedPermissionIds = Array.from(set);
        },

        clearModulePermissions(ids) {
            this.selectedPermissionIds = this.selectedPermissionIds.filter((id) => ! ids.includes(id));
        },

        matchesSyncSearch(text) {
            const q = this.syncSearch.trim().toLowerCase();
            return q === '' || text.toLowerCase().includes(q);
        },
    }"
    @keydown.escape.window="permModalOpen = false; syncModalOpen = false"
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

    {{-- Ringkasan KPI --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Role Tenant</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['total_roles'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Master Permissions</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['total_permissions'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Cakupan Modul</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['total_modules'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Assignment Role</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['total_assignments'] }}</p>
        </div>
    </div>

    {{-- Bagian 1: Matriks Role & Sync Permission --}}
    <x-ui.card title="Matriks Role & Hak Akses RS" subtitle="Role bersifat tenant-scoped; klik Atur Permission untuk sinkronisasi hak akses role pada tenant ini">
        <x-slot:actions>
            <a href="{{ route('admin.iam.users.index') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                &larr; Kembali ke Pengguna
            </a>
            <x-ui.button type="button" variant="primary" @click="openCreatePermission()" class="text-xs">
                + Tambah Permission
            </x-ui.button>
        </x-slot:actions>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($roles as $role)
                <div class="flex flex-col justify-between rounded-xl border border-slate-200/80 p-4 dark:border-slate-800">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ $role->name }}</h3>
                                <p class="font-mono text-xs text-sky-600 dark:text-cyan-400">{{ $role->code }}</p>
                            </div>
                            <x-ui.badge variant="neutral">{{ $role->permissions->count() }} izin</x-ui.badge>
                        </div>

                        @if ($role->description)
                            <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">{{ $role->description }}</p>
                        @endif

                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @forelse ($role->permissions as $perm)
                                <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ $perm->name }}</span>
                            @empty
                                <span class="text-xs italic text-slate-400">Belum ada permission terpasang</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="mt-4 border-t border-slate-200/70 pt-3 dark:border-slate-800">
                        <button
                            type="button"
                            @click="openSyncModal(
                                @js($role->name),
                                @js($role->code),
                                '{{ route('admin.iam.roles.permissions.sync', $role) }}',
                                @js($role->permissions->pluck('id')->values()->all())
                            )"
                            class="w-full cursor-pointer rounded-xl border border-sky-300 bg-sky-50/60 px-3 py-1.5 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300 dark:hover:bg-cyan-500/20"
                        >
                            Atur Permission Role
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </x-ui.card>

    {{-- Bagian 2: Master Permissions (Global) --}}
    <x-ui.card title="Master Permissions (master.permissions)" subtitle="Katalog permission global berformat module.resource.action (lintas tenant)">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" @click="openCreatePermission()" class="text-xs">
                + Tambah Permission
            </x-ui.button>
        </x-slot:actions>

        <form method="GET" action="{{ route('admin.iam.roles.index') }}" class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-12">
            <div class="md:col-span-5">
                <input
                    type="text"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari nama permission, modul, atau deskripsi..."
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
            </div>
            <div class="md:col-span-4">
                <select name="module" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Modul</option>
                    @foreach ($modules as $mod)
                        <option value="{{ $mod }}" @selected($selectedModule === $mod)>{{ strtoupper($mod) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2 md:col-span-3">
                <x-ui.button type="submit" variant="secondary" class="w-full text-xs">Filter</x-ui.button>
                @if ($search !== '' || $selectedModule !== '')
                    <a href="{{ route('admin.iam.roles.index') }}" class="inline-flex min-h-[40px] items-center rounded-xl border border-slate-300 px-3 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                <thead class="text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="py-2.5 pr-4">Nama Permission</th>
                        <th class="px-4 py-2.5">Modul</th>
                        <th class="px-4 py-2.5">Deskripsi</th>
                        <th class="px-4 py-2.5 text-right">Role Terkait</th>
                        <th class="py-2.5 pl-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                    @forelse ($permissions as $perm)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="py-2.5 pr-4 font-mono font-semibold text-slate-900 dark:text-white">
                                {{ $perm->name }}
                            </td>
                            <td class="px-4 py-2.5">
                                <x-ui.badge variant="primary">{{ strtoupper($perm->module) }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-2.5 text-slate-600 dark:text-slate-300">
                                {{ $perm->description ?: '—' }}
                            </td>
                            <td class="px-4 py-2.5 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                {{ $permissionRoleCounts[$perm->id] ?? 0 }} role
                            </td>
                            <td class="py-2.5 pl-4 text-right">
                                <button
                                    type="button"
                                    @click="openEditPermission(@js([
                                        'name' => $perm->name,
                                        'module' => $perm->module,
                                        'description' => $perm->description,
                                    ]), '{{ route('admin.iam.permissions.update', $perm) }}')"
                                    class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                                Tidak ada permission yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Modal: Tambah / Edit Permission --}}
    <div
        x-show="permModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="permission-modal-title"
    >
        <div @click="permModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 id="permission-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white" x-text="permModalMode === 'edit' ? 'Edit Permission' : 'Tambah Permission Baru'"></h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Format standar: <code class="font-mono">module.resource.action</code></p>
                </div>
                <button type="button" @click="permModalOpen = false" class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" :action="permAction" class="space-y-4 p-5">
                @csrf
                <template x-if="permModalMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_form_mode" :value="permModalMode === 'edit' ? 'edit_permission' : 'create_permission'">
                <input type="hidden" name="_form_action" :value="permAction">

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="perm_name" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Nama Permission <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="perm_name"
                            name="name"
                            x-model="permForm.name"
                            @blur="syncModuleFromName()"
                            required
                            maxlength="120"
                            placeholder="billing.invoice.approve"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs lowercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('name')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="perm_module" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Modul <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="perm_module"
                            name="module"
                            x-model="permForm.module"
                            required
                            maxlength="64"
                            placeholder="billing"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs lowercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('module')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="perm_description" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Deskripsi
                    </label>
                    <input
                        id="perm_description"
                        name="description"
                        x-model="permForm.description"
                        maxlength="255"
                        placeholder="Keterangan singkat hak akses (opsional)"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="permModalOpen = false" class="text-xs">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="permModalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Permission'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Sync Permissions ke Role --}}
    <div
        x-show="syncModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sync-role-permissions-modal-title"
    >
        <div @click="syncModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 id="sync-role-permissions-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white">
                        Atur Permission Role — <span x-text="syncRoleName"></span>
                    </h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Kode: <span class="font-mono text-sky-600 dark:text-cyan-400" x-text="syncRoleCode"></span>
                        • <span class="font-mono tabular-nums font-semibold text-slate-700 dark:text-slate-200" x-text="selectedPermissionIds.length"></span> permission dipilih
                    </p>
                </div>
                <button type="button" @click="syncModalOpen = false" class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" :action="syncAction" class="flex min-h-0 flex-1 flex-col">
                @csrf
                @method('PUT')

                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-slate-50/70 px-5 py-3 dark:border-slate-800 dark:bg-slate-950/40">
                    <input
                        type="text"
                        x-model="syncSearch"
                        placeholder="Filter cepat nama permission / modul..."
                        class="min-h-[36px] flex-1 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                    >
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="selectedPermissionIds = [...allPermissionIds]" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1.5 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                            Pilih Semua
                        </button>
                        <button type="button" @click="selectedPermissionIds = []" class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1.5 text-[11px] font-medium text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                            Kosongkan
                        </button>
                    </div>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto p-5">
                    @foreach ($allPermissionsGrouped as $moduleName => $modulePermissions)
                        @php
                            $modIds = $modulePermissions->pluck('id')->values()->all();
                        @endphp
                        <div class="rounded-xl border border-slate-200/80 p-3.5 dark:border-slate-800">
                            <div class="mb-2.5 flex items-center justify-between gap-2">
                                <span class="font-mono text-xs font-semibold uppercase tracking-wider text-sky-700 dark:text-cyan-400">
                                    {{ $moduleName }}
                                </span>
                                <div class="flex items-center gap-2 text-[11px]">
                                    <button type="button" @click="selectModulePermissions(@js($modIds))" class="cursor-pointer text-sky-600 hover:underline dark:text-cyan-400">Pilih Modul</button>
                                    <span class="text-slate-300 dark:text-slate-700">|</span>
                                    <button type="button" @click="clearModulePermissions(@js($modIds))" class="cursor-pointer text-slate-500 hover:underline dark:text-slate-400">Reset</button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                @foreach ($modulePermissions as $perm)
                                    <label
                                        x-show="matchesSyncSearch(@js($perm->name.' '.$perm->module.' '.($perm->description ?? '')))"
                                        class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200/70 px-2.5 py-2 text-xs hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/60"
                                    >
                                        <input
                                            type="checkbox"
                                            name="permission_ids[]"
                                            value="{{ $perm->id }}"
                                            :checked="selectedPermissionIds.includes('{{ $perm->id }}')"
                                            @change="togglePermission('{{ $perm->id }}')"
                                            class="mt-0.5 h-4 w-4 rounded border-slate-300 text-sky-600"
                                        >
                                        <span class="min-w-0">
                                            <span class="block truncate font-mono font-medium text-slate-900 dark:text-white">{{ $perm->name }}</span>
                                            @if ($perm->description)
                                                <span class="block text-[11px] text-slate-500 dark:text-slate-400">{{ $perm->description }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 px-5 py-3.5 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="syncModalOpen = false" class="text-xs">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">Simpan Hak Akses Role</x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
