@extends('layouts.app')

@section('title', 'Manajemen Penjamin & Payplan')
@section('page_title', 'Master Penjamin & Payplan (Payer Plans)')

@section('content')
<div
    x-data="{
        payerModalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create_payer', 'edit_payer'], true) ? 'true' : 'false' }},
        payerModalMode: '{{ old('_form_mode', 'create_payer') === 'edit_payer' ? 'edit' : 'create' }}',
        payerAction: '{{ old('_form_action', route('admin.master.payers.store')) }}',
        payerForm: {
            code: @js(old('code', '')),
            name: @js(old('name', '')),
            type: @js(old('type', 'bpjs')),
            is_active: {{ old('is_active', '1') ? 'true' : 'false' }},
        },

        planModalOpen: {{ $errors->any() && in_array(old('_form_mode'), ['create_plan', 'edit_plan'], true) ? 'true' : 'false' }},
        planModalMode: '{{ old('_form_mode', 'create_plan') === 'edit_plan' ? 'edit' : 'create' }}',
        planAction: '{{ old('_form_action', '') }}',
        planPayerName: @js(old('_payer_name', '')),
        planForm: {
            class_name: @js(old('class_name', '')),
            coverage_percent: @js(old('coverage_percent', '')),
            copay_amount: @js(old('copay_amount', '')),
            plafon_amount: @js(old('plafon_amount', '')),
            requires_sep: {{ old('requires_sep') ? 'true' : 'false' }},
            requires_referral: {{ old('requires_referral') ? 'true' : 'false' }},
            notes: @js(old('notes', '')),
            is_active: {{ old('is_active', '1') ? 'true' : 'false' }},
        },

        openCreatePayer() {
            this.payerModalMode = 'create';
            this.payerAction = '{{ route('admin.master.payers.store') }}';
            this.payerForm = { code: '', name: '', type: 'bpjs', is_active: true };
            this.payerModalOpen = true;
        },

        openEditPayer(payer, updateUrl) {
            this.payerModalMode = 'edit';
            this.payerAction = updateUrl;
            this.payerForm = {
                code: payer.code ?? '',
                name: payer.name ?? '',
                type: payer.type ?? 'bpjs',
                is_active: Boolean(payer.is_active),
            };
            this.payerModalOpen = true;
        },

        openCreatePlan(payerName, storeUrl) {
            this.planModalMode = 'create';
            this.planAction = storeUrl;
            this.planPayerName = payerName;
            this.planForm = {
                class_name: '',
                coverage_percent: '100',
                copay_amount: '',
                plafon_amount: '',
                requires_sep: false,
                requires_referral: false,
                notes: '',
                is_active: true,
            };
            this.planModalOpen = true;
        },

        openEditPlan(payerName, plan, updateUrl) {
            const rules = plan.coverage_rules || {};
            this.planModalMode = 'edit';
            this.planAction = updateUrl;
            this.planPayerName = payerName;
            this.planForm = {
                class_name: plan.class_name ?? '',
                coverage_percent: rules.coverage_percent ?? '',
                copay_amount: rules.copay_amount ?? '',
                plafon_amount: rules.plafon_amount ?? '',
                requires_sep: Boolean(rules.requires_sep),
                requires_referral: Boolean(rules.requires_referral),
                notes: rules.notes ?? '',
                is_active: Boolean(plan.is_active),
            };
            this.planModalOpen = true;
        },
    }"
    @keydown.escape.window="payerModalOpen = false; planModalOpen = false"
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
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Penjamin</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-slate-900 dark:text-white">{{ $stats['total_payers'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Penjamin Aktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['active_payers'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Total Payplan</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-sky-600 dark:text-cyan-400">{{ $stats['total_plans'] }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900/80">
            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Payplan Aktif</p>
            <p class="mt-1 font-mono text-2xl font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $stats['active_plans'] }}</p>
        </div>
    </div>

    {{-- Filter & Pencarian --}}
    <x-ui.card title="Daftar Penjamin & Payplan" subtitle="Kelola penjamin (Umum, BPJS, Asuransi, Perusahaan) beserta kelas paket & aturan tanggungan">
        <x-slot:actions>
            <x-ui.button type="button" variant="primary" @click="openCreatePayer()" class="text-xs">
                + Tambah Penjamin
            </x-ui.button>
        </x-slot:actions>

        <form method="GET" action="{{ route('admin.master.payers.index') }}" class="mb-5 grid grid-cols-1 gap-3 md:grid-cols-12">
            <div class="md:col-span-5">
                <input
                    type="text"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Cari kode/nama penjamin atau nama payplan..."
                    class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                >
            </div>
            <div class="md:col-span-3">
                <select name="type" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Jenis Penjamin</option>
                    @foreach ($payerTypes as $payerType)
                        <option value="{{ $payerType->value }}" @selected($selectedType === $payerType->value)>
                            {{ $payerType->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <select name="status" class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($selectedStatus === 'active')>Aktif</option>
                    <option value="inactive" @selected($selectedStatus === 'inactive')>Nonaktif</option>
                </select>
            </div>
            <div class="flex items-center gap-2 md:col-span-2">
                <x-ui.button type="submit" variant="secondary" class="w-full text-xs">Filter</x-ui.button>
                @if ($search !== '' || $selectedType !== '' || $selectedStatus !== '')
                    <a href="{{ route('admin.master.payers.index') }}" class="inline-flex min-h-[40px] items-center rounded-xl border border-slate-300 px-3 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">
                        Reset
                    </a>
                @endif
            </div>
        </form>

        @if ($payers->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">
                Belum ada data penjamin yang sesuai filter. Klik <strong>+ Tambah Penjamin</strong> untuk memulai.
            </div>
        @else
            <div class="space-y-4">
                @foreach ($payers as $payer)
                    <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-slate-50/40 dark:border-slate-800 dark:bg-slate-950/30">
                        {{-- Header Penjamin --}}
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 bg-white px-4 py-3.5 dark:border-slate-800 dark:bg-slate-900/70">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="rounded-lg bg-sky-50 px-2.5 py-1 font-mono text-xs font-semibold text-sky-700 dark:bg-cyan-500/10 dark:text-cyan-300">
                                    {{ $payer->code }}
                                </span>
                                <h3 class="text-sm font-semibold text-slate-900 dark:text-white">{{ $payer->name }}</h3>
                                <x-ui.badge :variant="$payer->type->badgeVariant()">{{ $payer->type->label() }}</x-ui.badge>
                                <x-ui.badge :variant="$payer->is_active ? 'verified' : 'neutral'">
                                    {{ $payer->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-ui.badge>
                                <span class="font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">
                                    {{ $payer->plans_count }} payplan
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="openCreatePlan(@js($payer->name), '{{ route('admin.master.payers.plans.store', $payer) }}')"
                                    class="cursor-pointer rounded-xl border border-sky-300 bg-sky-50/60 px-3 py-1.5 text-xs font-medium text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300 dark:hover:bg-cyan-500/20"
                                >
                                    + Tambah Payplan
                                </button>
                                <button
                                    type="button"
                                    @click="openEditPayer(@js([
                                        'code' => $payer->code,
                                        'name' => $payer->name,
                                        'type' => $payer->type->value,
                                        'is_active' => $payer->is_active,
                                    ]), '{{ route('admin.master.payers.update', $payer) }}')"
                                    class="cursor-pointer rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                >
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.master.payers.toggle', $payer) }}" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button
                                        type="submit"
                                        class="cursor-pointer rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                    >
                                        {{ $payer->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Tabel Payplan --}}
                        <div class="overflow-x-auto">
                            @if ($payer->plans->isEmpty())
                                <div class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400">
                                    Belum ada kelas/payplan terdaftar untuk penjamin ini.
                                </div>
                            @else
                                <table class="min-w-full divide-y divide-slate-200/70 text-left text-xs dark:divide-slate-800">
                                    <thead class="bg-slate-50/80 text-[11px] uppercase tracking-wider text-slate-500 dark:bg-slate-900/40 dark:text-slate-400">
                                        <tr>
                                            <th class="px-4 py-2.5">Kelas / Nama Payplan</th>
                                            <th class="px-4 py-2.5">Tanggungan &amp; Plafon</th>
                                            <th class="px-4 py-2.5">Syarat &amp; Catatan</th>
                                            <th class="px-4 py-2.5">Status</th>
                                            <th class="px-4 py-2.5 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200/60 dark:divide-slate-800/70">
                                        @foreach ($payer->plans as $plan)
                                            @php
                                                $rules = $plan->coverage_rules ?? [];
                                            @endphp
                                            <tr class="hover:bg-white/70 dark:hover:bg-slate-900/40">
                                                <td class="px-4 py-2.5 font-semibold text-slate-900 dark:text-white">
                                                    {{ $plan->class_name }}
                                                </td>
                                                <td class="px-4 py-2.5 font-mono tabular-nums text-slate-700 dark:text-slate-300">
                                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                        @if (isset($rules['coverage_percent']))
                                                            <span>Tanggungan: <strong>{{ number_format((float) $rules['coverage_percent'], 0) }}%</strong></span>
                                                        @endif
                                                        @if (isset($rules['copay_amount']))
                                                            <span>Co-pay: <strong>Rp {{ number_format((float) $rules['copay_amount'], 0, ',', '.') }}</strong></span>
                                                        @endif
                                                        @if (isset($rules['plafon_amount']))
                                                            <span>Plafon: <strong>Rp {{ number_format((float) $rules['plafon_amount'], 0, ',', '.') }}</strong></span>
                                                        @endif
                                                        @if (! isset($rules['coverage_percent']) && ! isset($rules['copay_amount']) && ! isset($rules['plafon_amount']))
                                                            <span class="text-slate-400">—</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-4 py-2.5 text-slate-600 dark:text-slate-300">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        @if (! empty($rules['requires_sep']))
                                                            <x-ui.badge variant="warning">Wajib SEP</x-ui.badge>
                                                        @endif
                                                        @if (! empty($rules['requires_referral']))
                                                            <x-ui.badge variant="primary">Wajib Rujukan</x-ui.badge>
                                                        @endif
                                                        @if (! empty($rules['notes']))
                                                            <span class="text-[11px] text-slate-500 dark:text-slate-400">{{ $rules['notes'] }}</span>
                                                        @endif
                                                        @if (empty($rules['requires_sep']) && empty($rules['requires_referral']) && empty($rules['notes']))
                                                            <span class="text-slate-400">—</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-4 py-2.5">
                                                    <x-ui.badge :variant="$plan->is_active ? 'verified' : 'neutral'">
                                                        {{ $plan->is_active ? 'Aktif' : 'Nonaktif' }}
                                                    </x-ui.badge>
                                                </td>
                                                <td class="px-4 py-2.5 text-right">
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button
                                                            type="button"
                                                            @click="openEditPlan(@js($payer->name), @js([
                                                                'class_name' => $plan->class_name,
                                                                'coverage_rules' => $plan->coverage_rules,
                                                                'is_active' => $plan->is_active,
                                                            ]), '{{ route('admin.master.payer_plans.update', $plan) }}')"
                                                            class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                                                        >
                                                            Edit
                                                        </button>
                                                        <form method="POST" action="{{ route('admin.master.payer_plans.toggle', $plan) }}" class="inline">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button
                                                                type="submit"
                                                                class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-medium text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                                            >
                                                                {{ $plan->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                            </button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-ui.card>

    {{-- Modal: Tambah / Edit Penjamin (Payer) --}}
    <div
        x-show="payerModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="payer-modal-title"
    >
        <div @click="payerModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 id="payer-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white" x-text="payerModalMode === 'edit' ? 'Edit Penjamin' : 'Tambah Penjamin Baru'"></h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Master penjamin biaya layanan pasien (`master.payers`)</p>
                </div>
                <button type="button" @click="payerModalOpen = false" class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" :action="payerAction" class="space-y-4 p-5">
                @csrf
                <template x-if="payerModalMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_form_mode" :value="payerModalMode === 'edit' ? 'edit_payer' : 'create_payer'">
                <input type="hidden" name="_form_action" :value="payerAction">

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="payer_code" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Kode Penjamin <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="payer_code"
                            name="code"
                            x-model="payerForm.code"
                            required
                            maxlength="48"
                            placeholder="BPJS / PRUDENTIAL / UMUM"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs uppercase dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                        @error('code')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="payer_type" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Jenis Penjamin <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="payer_type"
                            name="type"
                            x-model="payerForm.type"
                            required
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                            @foreach ($payerTypes as $payerType)
                                <option value="{{ $payerType->value }}">{{ $payerType->label() }}</option>
                            @endforeach
                        </select>
                        @error('type')
                            <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label for="payer_name" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Nama Penjamin <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="payer_name"
                        name="name"
                        x-model="payerForm.name"
                        required
                        maxlength="180"
                        placeholder="BPJS Kesehatan / PT Asuransi Prudential"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                    @error('name')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="payerForm.is_active" class="h-4 w-4 rounded border-slate-300 text-sky-600">
                    <span>Aktif (dapat dipilih saat registrasi kunjungan)</span>
                </label>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="payerModalOpen = false" class="text-xs">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="payerModalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Penjamin'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Tambah / Edit Payplan (PayerPlan) --}}
    <div
        x-show="planModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="plan-modal-title"
    >
        <div @click="planModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 id="plan-modal-title" class="text-sm font-semibold text-slate-900 dark:text-white" x-text="planModalMode === 'edit' ? 'Edit Payplan' : 'Tambah Payplan Baru'"></h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Penjamin: <strong class="text-slate-700 dark:text-slate-200" x-text="planPayerName"></strong>
                    </p>
                </div>
                <button type="button" @click="planModalOpen = false" class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" :action="planAction" class="space-y-4 p-5">
                @csrf
                <template x-if="planModalMode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <input type="hidden" name="_form_mode" :value="planModalMode === 'edit' ? 'edit_plan' : 'create_plan'">
                <input type="hidden" name="_form_action" :value="planAction">
                <input type="hidden" name="_payer_name" :value="planPayerName">

                <div>
                    <label for="plan_class_name" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Nama Kelas / Paket Payplan <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="plan_class_name"
                        name="class_name"
                        x-model="planForm.class_name"
                        required
                        maxlength="64"
                        placeholder="Kelas 1 / Kelas 2 / VIP / Executive"
                        class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    >
                    @error('class_name')
                        <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label for="plan_coverage_percent" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Tanggungan (%)
                        </label>
                        <input
                            id="plan_coverage_percent"
                            name="coverage_percent"
                            type="number"
                            step="0.01"
                            min="0"
                            max="100"
                            x-model="planForm.coverage_percent"
                            placeholder="100"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                    <div>
                        <label for="plan_copay_amount" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Co-pay (Rp)
                        </label>
                        <input
                            id="plan_copay_amount"
                            name="copay_amount"
                            type="number"
                            step="1000"
                            min="0"
                            x-model="planForm.copay_amount"
                            placeholder="0"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                    <div>
                        <label for="plan_plafon_amount" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            Plafon (Rp)
                        </label>
                        <input
                            id="plan_plafon_amount"
                            name="plafon_amount"
                            type="number"
                            step="1000"
                            min="0"
                            x-model="planForm.plafon_amount"
                            placeholder="Opsional"
                            class="block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                        >
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="requires_sep" value="0">
                        <input type="checkbox" name="requires_sep" value="1" x-model="planForm.requires_sep" class="h-4 w-4 rounded border-slate-300 text-sky-600">
                        <span>Wajib SEP</span>
                    </label>
                    <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                        <input type="hidden" name="requires_referral" value="0">
                        <input type="checkbox" name="requires_referral" value="1" x-model="planForm.requires_referral" class="h-4 w-4 rounded border-slate-300 text-sky-600">
                        <span>Wajib Rujukan</span>
                    </label>
                </div>

                <div>
                    <label for="plan_notes" class="mb-1 block text-xs font-semibold text-slate-700 dark:text-slate-300">
                        Catatan Aturan Penjaminan
                    </label>
                    <textarea
                        id="plan_notes"
                        name="notes"
                        rows="2"
                        maxlength="500"
                        x-model="planForm.notes"
                        placeholder="Ketentuan khusus obat formularium, selisih kelas, dll. (opsional)"
                        class="block w-full rounded-xl border border-slate-300 bg-white p-3 text-xs dark:border-slate-700 dark:bg-slate-950/60 dark:text-white"
                    ></textarea>
                </div>

                <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" x-model="planForm.is_active" class="h-4 w-4 rounded border-slate-300 text-sky-600">
                    <span>Payplan Aktif</span>
                </label>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button type="button" variant="secondary" @click="planModalOpen = false" class="text-xs">Batal</x-ui.button>
                    <x-ui.button type="submit" variant="primary" class="text-xs">
                        <span x-text="planModalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Payplan'"></span>
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
