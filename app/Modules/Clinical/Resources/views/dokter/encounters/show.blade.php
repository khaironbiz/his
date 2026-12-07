@extends('layouts.app')

@section('title', 'CPPT SOAP — '.$encounter->patient->full_name)
@section('page_title', 'Workspace Klinis — CPPT SOAP & Ringkasan Klinis')

@section('content')
<div
    x-data="{
        createSoapModalOpen: {{ $errors->any() && ! $errors->has('items') ? 'true' : 'false' }},
        createRxModalOpen: {{ $errors->has('items') ? 'true' : 'false' }},
        detailModalOpen: false,
        rxDetailModalOpen: false,
        rxFhirModalOpen: false,
        rxFhirModalTitle: 'HL7 FHIR R4 JSON',
        rxFhirPreview: '',
        selectedNote: null,
        selectedRx: null,
        rxMode: 'single',
        rxSearchUrl: '{{ route('dokter.pharmacy.medications.search') }}',
        rxSearchQuery: '',
        rxSearching: false,
        rxHasSearched: false,
        rxResults: [],
        rxSelectedMed: null,
        rxDraft: { dose: '', route: 'O', frequency: '', timing_when: '', until_finished: false, duration: '', instructions: '', qty: 1, dosage_form: 'TAB', repeats_allowed: 0, dispense_interval_days: 1 },
        rxCompound: { name: '', code: '', medication_type: 'SD', ingredients: [], dose: '1 CAP', route: 'O', frequency: '', timing_when: '', until_finished: false, duration: '', instructions: '', qty: 10, dosage_form: 'CAP', repeats_allowed: 0, dispense_interval_days: 1 },
        rxDraftError: '',
        rxItems: [],
        openDetail(note) {
            this.selectedNote = note;
            this.detailModalOpen = true;
        },
        openRxDetail(rx) {
            this.selectedRx = rx;
            this.rxDetailModalOpen = true;
        },
        async openFhirJson(url, title) {
            this.rxFhirModalTitle = title;
            this.rxFhirPreview = 'Memuat HL7 FHIR R4 JSON...';
            this.rxFhirModalOpen = true;
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/fhir+json, application/json' } });
                const json = await res.json();
                this.rxFhirPreview = JSON.stringify(json, null, 2);
            } catch (e) {
                this.rxFhirPreview = 'Gagal memuat FHIR JSON.';
            }
        },
        async searchMedications() {
            const q = this.rxSearchQuery.trim();
            if (!q) {
                this.rxResults = [];
                this.rxHasSearched = false;
                return;
            }
            this.rxSearching = true;
            this.rxHasSearched = false;
            this.rxDraftError = '';
            try {
                const res = await fetch(this.rxSearchUrl + '?q=' + encodeURIComponent(q), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await res.json();
                this.rxResults = Array.isArray(json.data) ? json.data : [];
                this.rxHasSearched = true;
            } catch (e) {
                this.rxResults = [];
                this.rxHasSearched = true;
            } finally {
                this.rxSearching = false;
            }
        },
        inferDrugForm(med) {
            if (med?.dosage_form) return med.dosage_form;
            const n = (med?.name || '').toLowerCase();
            if (n.includes('kapsul') || n.includes('caps')) return 'CAP';
            if (n.includes('sirup') || n.includes('syrup') || n.includes('botol')) return 'BTL';
            if (n.includes('ampul')) return 'AMP';
            if (n.includes('vial') || n.includes('insulin')) return 'VIAL';
            if (n.includes('sachet')) return 'SACH';
            if (n.includes('puyer') || n.includes('serbuk')) return 'POWD';
            if (n.includes('krim') || n.includes('cream')) return 'CREAM';
            if (n.includes('salep') || n.includes('oint')) return 'OINT';
            if (n.includes('tetes') || n.includes('drop')) return 'DROP';
            if (n.includes('supp')) return 'SUPP';
            if (n.includes('inj')) return 'INJ';
            return 'TAB';
        },
        selectMedication(med) {
            if (this.rxMode === 'compound') {
                this.addCompoundIngredient(med);
                return;
            }
            this.rxSelectedMed = med;
            this.rxDraft = { dose: '', route: 'O', frequency: '', timing_when: '', until_finished: false, duration: '', instructions: '', qty: 1, dosage_form: this.inferDrugForm(med), repeats_allowed: 0, dispense_interval_days: 1 };
            this.rxDraftError = '';
        },
        addCompoundIngredient(med) {
            if (!this.rxCompound.ingredients.some((i) => i.medication_id === med.id)) {
                this.rxCompound.ingredients.push({
                    medication_id: med.id,
                    name: med.name,
                    kfa_code: med.kfa_code || '',
                    is_high_alert: Boolean(med.is_high_alert),
                    qty: 500,
                    uom: 'mg'
                });
            }
            this.rxDraftError = '';
        },
        removeCompoundIngredient(index) {
            this.rxCompound.ingredients.splice(index, 1);
        },
        addMedicationItem() {
            if (!this.rxSelectedMed) {
                this.rxDraftError = 'Pilih obat terlebih dahulu.';
                return;
            }
            if (!this.rxDraft.dose.trim() || !this.rxDraft.frequency.trim() || Number(this.rxDraft.qty) <= 0) {
                this.rxDraftError = 'Dosis, frekuensi, dan jumlah (> 0) wajib diisi.';
                return;
            }
            this.rxItems.push({
                is_compound: false,
                medication_id: this.rxSelectedMed.id,
                compound_name: '',
                compound_code: '',
                medication_type: 'NC',
                name: this.rxSelectedMed.name,
                is_high_alert: Boolean(this.rxSelectedMed.is_high_alert),
                dose: this.rxDraft.dose.trim(),
                route: this.rxDraft.route || 'O',
                frequency: this.rxDraft.frequency.trim(),
                timing_when: this.rxDraft.timing_when || '',
                until_finished: Boolean(this.rxDraft.until_finished),
                duration: this.rxDraft.duration.trim(),
                instructions: this.rxDraft.instructions.trim(),
                qty: Number(this.rxDraft.qty),
                dosage_form: this.rxDraft.dosage_form || 'TAB',
                repeats_allowed: Math.max(0, Number(this.rxDraft.repeats_allowed || 0)),
                dispense_interval_days: Math.max(1, Number(this.rxDraft.dispense_interval_days || 1)),
                ingredients: []
            });
            this.rxSelectedMed = null;
            this.rxSearchQuery = '';
            this.rxResults = [];
            this.rxHasSearched = false;
            this.rxDraft = { dose: '', route: 'O', frequency: '', timing_when: '', until_finished: false, duration: '', instructions: '', qty: 1, dosage_form: 'TAB', repeats_allowed: 0, dispense_interval_days: 1 };
            this.rxDraftError = '';
        },
        addCompoundItem() {
            if (!this.rxCompound.name.trim()) {
                this.rxDraftError = 'Nama obat racikan wajib diisi.';
                return;
            }
            if (this.rxCompound.ingredients.length === 0) {
                this.rxDraftError = 'Tambahkan minimal 1 bahan obat untuk racikan.';
                return;
            }
            if (this.rxCompound.ingredients.some((i) => Number(i.qty) <= 0)) {
                this.rxDraftError = 'Takaran tiap bahan racikan harus lebih dari 0.';
                return;
            }
            if (!this.rxCompound.dose.trim() || !this.rxCompound.frequency.trim() || Number(this.rxCompound.qty) <= 0) {
                this.rxDraftError = 'Dosis, frekuensi, dan jumlah sediaan racikan (> 0) wajib diisi.';
                return;
            }
            this.rxItems.push({
                is_compound: true,
                medication_id: '',
                compound_name: this.rxCompound.name.trim(),
                compound_code: this.rxCompound.code.trim(),
                medication_type: this.rxCompound.medication_type || 'SD',
                name: this.rxCompound.name.trim(),
                is_high_alert: this.rxCompound.ingredients.some((i) => i.is_high_alert),
                dose: this.rxCompound.dose.trim(),
                route: this.rxCompound.route || 'O',
                frequency: this.rxCompound.frequency.trim(),
                timing_when: this.rxCompound.timing_when || '',
                until_finished: Boolean(this.rxCompound.until_finished),
                duration: this.rxCompound.duration.trim(),
                instructions: this.rxCompound.instructions.trim(),
                qty: Number(this.rxCompound.qty),
                dosage_form: this.rxCompound.dosage_form || 'CAP',
                repeats_allowed: Math.max(0, Number(this.rxCompound.repeats_allowed || 0)),
                dispense_interval_days: Math.max(1, Number(this.rxCompound.dispense_interval_days || 1)),
                ingredients: this.rxCompound.ingredients.map((i) => ({
                    medication_id: i.medication_id,
                    name: i.name,
                    qty: Number(i.qty),
                    uom: i.uom || 'mg'
                }))
            });
            this.rxCompound = { name: '', code: '', medication_type: 'SD', ingredients: [], dose: '1 CAP', route: 'O', frequency: '', timing_when: '', until_finished: false, duration: '', instructions: '', qty: 10, dosage_form: 'CAP', repeats_allowed: 0, dispense_interval_days: 1 };
            this.rxSearchQuery = '';
            this.rxResults = [];
            this.rxHasSearched = false;
            this.rxDraftError = '';
        },
        removeMedicationItem(index) {
            this.rxItems.splice(index, 1);
        }
    }"
    @keydown.escape.window="detailModalOpen = false; rxDetailModalOpen = false; createSoapModalOpen = false; createRxModalOpen = false; rxFhirModalOpen = false"
    class="w-full space-y-5"
>
    @php
        $activeAllergies = $encounter->patient->allergies->where('clinical_status', 'active');
    @endphp

    @if ($activeAllergies->isNotEmpty())
        <x-ui.alert-clinical level="critical" title="ALERGI AKTIF (CDS) — {{ $encounter->patient->full_name }} ({{ $encounter->patient->mrn }})">
            {{ $activeAllergies->map(fn ($a) => "{$a->substance_name} [{$a->criticality}] — {$a->reaction}")->implode(' | ') }}
        </x-ui.alert-clinical>
    @endif

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        {{-- Left Column: CPPT (SOAP) List Table --}}
        <div class="space-y-5 lg:col-span-8">
            <x-ui.card
                title="Riwayat CPPT (SOAP) Terintegrasi"
                subtitle="Pasien: {{ $encounter->patient->full_name }} • RM {{ $encounter->patient->mrn }} • {{ $encounter->class->value }}"
            >
                <x-slot:actions>
                    <x-ui.button variant="primary" @click="createSoapModalOpen = true">
                        + Tambah SOAP (CPPT)
                    </x-ui.button>
                </x-slot:actions>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                        <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="py-3 pr-4">Tanggal &amp; Jam</th>
                                <th class="px-4 py-3">Penulis</th>
                                <th class="px-4 py-3">Profesi</th>
                                <th class="py-3 pl-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            @forelse ($encounter->clinicalNotes as $note)
                                @php
                                    $authorName = $note->author?->name ?? 'Tenaga Medis';
                                    $professionName = $note->resolvedProfessionName();
                                    $notePayload = [
                                        'id' => $note->id,
                                        'date' => $note->created_at?->format('d M Y') ?? '-',
                                        'time' => $note->created_at?->format('H:i') ?? '-',
                                        'author' => $authorName,
                                        'profession' => $professionName,
                                        'verified' => $note->verified_by_dpjp_id !== null,
                                        'verified_by' => $note->verifiedByDpjp?->name,
                                        'verified_at' => $note->verified_at?->format('d M Y H:i'),
                                        'subjective' => $note->subjective,
                                        'objective' => $note->objective ?: '-',
                                        'assessment' => $note->assessment,
                                        'plan' => $note->plan,
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                    <td class="whitespace-nowrap py-3 pr-4">
                                        <p class="font-mono text-xs font-semibold tabular-nums text-slate-900 dark:text-white">
                                            {{ $note->created_at?->format('d M Y') }}
                                        </p>
                                        <p class="font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">
                                            {{ $note->created_at?->format('H:i') }} WIB
                                        </p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-slate-900 dark:text-white">{{ $authorName }}</p>
                                        <div class="mt-0.5">
                                            @if ($note->verified_by_dpjp_id)
                                                <x-ui.badge variant="verified">Terverifikasi DPJP</x-ui.badge>
                                            @else
                                                <x-ui.badge variant="warning">Menunggu Verifikasi DPJP</x-ui.badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-ui.badge variant="primary">{{ $professionName }}</x-ui.badge>
                                    </td>
                                    <td class="py-3 pl-4 text-right">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                @click="openDetail(@js($notePayload))"
                                                class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                            >
                                                Detail
                                            </button>
                                            @if (! $note->verified_by_dpjp_id && auth()->user()?->hasRole('dokter'))
                                                <form method="POST" action="{{ route('dokter.clinical.notes.verify-dpjp', $note) }}" class="inline">
                                                    @csrf
                                                    <button
                                                        type="submit"
                                                        class="cursor-pointer rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-300"
                                                    >
                                                        Verifikasi DPJP
                                                    </button>
                                                </form>
                                            @endif
                                            <button
                                                type="button"
                                                @click="openFhirJson('{{ route('dokter.clinical.notes.fhir', $note) }}', 'HL7 FHIR R4 — Composition (CPPT SOAP / LOINC 11506-3)')"
                                                class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 font-mono text-[11px] text-slate-600 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
                                            >
                                                FHIR JSON
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-8 text-center text-xs text-slate-500">
                                        Belum ada CPPT pada kunjungan ini. Klik <strong>+ Tambah SOAP (CPPT)</strong> untuk membuat catatan baru.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.card>

            {{-- Resep Elektronik (E-Prescribing) --}}
            <x-ui.card
                title="Resep Elektronik (E-Prescribing)"
                subtitle="Daftar resep yang dikirim ke Instalasi Farmasi pada kunjungan ini"
            >
                @if (auth()->user()?->hasRole(['dokter', 'admin']))
                    <x-slot:actions>
                        <x-ui.button variant="primary" @click="createRxModalOpen = true">
                            + Buat Resep
                        </x-ui.button>
                    </x-slot:actions>
                @endif

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm dark:divide-slate-800">
                        <thead class="text-xs uppercase text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="py-3 pr-4">Tanggal &amp; Jam</th>
                                <th class="px-4 py-3">Nama Pengirim</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Count Item</th>
                                <th class="px-4 py-3 text-right">Sum Item</th>
                                <th class="py-3 pl-4 text-right">Detail</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            @forelse ($prescriptions as $rx)
                                @php
                                    $prescriberName = $rx->prescriber?->name ?? 'Dokter Penulis Resep';
                                    $countItem = $rx->items->count();
                                    $sumQtyRaw = (float) $rx->items->sum('qty');
                                    $sumQtyFormatted = rtrim(rtrim(number_format($sumQtyRaw, 2, '.', ''), '0'), '.');
                                    $rxPayload = [
                                        'id' => $rx->id,
                                        'prescription_number' => $rx->prescription_number,
                                        'date' => $rx->created_at?->format('d M Y') ?? '-',
                                        'time' => $rx->created_at?->format('H:i') ?? '-',
                                        'prescriber' => $prescriberName,
                                        'status' => strtoupper((string) $rx->status),
                                        'priority' => strtoupper((string) $rx->priority),
                                        'category' => strtoupper((string) ($rx->category ?: (strtoupper($encounter->class->value) === 'RI' ? 'inpatient' : 'outpatient'))),
                                        'count_item' => $countItem,
                                        'sum_item' => $sumQtyFormatted,
                                        'fhir_url' => route('dokter.pharmacy.prescriptions.fhir', $rx),
                                        'items' => $rx->items->map(static function ($item): array {
                                            $routeEnum = $item->route ? \App\Modules\Pharmacy\Domain\Enums\FhirMedicationRoute::tryFrom(strtoupper($item->route)) : null;
                                            $formEnum = \App\Modules\Pharmacy\Domain\Enums\FhirOrderableDrugForm::resolve(
                                                $item->dosage_form ?? $item->medication?->dosage_form,
                                                $item->is_compound ? $item->compound_name : $item->medication?->name,
                                            );

                                            return [
                                                'name' => $item->is_compound ? ($item->compound_name ?: 'Obat Racikan') : ($item->medication?->name ?? '-'),
                                                'is_compound' => (bool) $item->is_compound,
                                                'compound_code' => $item->compound_code,
                                                'medication_type' => strtoupper((string) ($item->medication_type ?: ($item->is_compound ? 'SD' : 'NC'))),
                                                'is_high_alert' => (bool) $item->is_high_alert,
                                                'is_stopped' => $item->isStopped(),
                                                'stop_reason' => $item->stop_reason,
                                                'dose' => $item->dose ?: '-',
                                                'route_label' => $routeEnum?->labelId() ?? ($item->route ?: '-'),
                                                'frequency' => $item->frequency ?: '-',
                                                'timing_when' => $item->timing_when,
                                                'until_finished' => (bool) $item->until_finished,
                                                'duration' => $item->duration,
                                                'repeats_allowed' => (int) ($item->repeats_allowed ?? 0),
                                                'instructions' => $item->instructions,
                                                'qty' => rtrim(rtrim(number_format((float) $item->qty, 2, '.', ''), '0'), '.'),
                                                'dosage_form_label' => $formEnum->labelId(),
                                                'ingredients' => $item->ingredients->map(static fn ($ing): array => [
                                                    'name' => $ing->medication?->name ?? 'Bahan',
                                                    'kfa_code' => $ing->medication?->kfa_code,
                                                    'qty' => rtrim(rtrim(number_format((float) $ing->qty, 2, '.', ''), '0'), '.'),
                                                    'uom' => $ing->uom ?: 'mg',
                                                ])->values()->all(),
                                            ];
                                        })->values()->all(),
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                    <td class="whitespace-nowrap py-3 pr-4">
                                        <p class="font-mono text-xs font-semibold tabular-nums text-slate-900 dark:text-white">
                                            {{ $rx->created_at?->format('d M Y') }}
                                        </p>
                                        <p class="font-mono text-[11px] tabular-nums text-slate-500 dark:text-slate-400">
                                            {{ $rx->created_at?->format('H:i') }} WIB
                                        </p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium text-slate-900 dark:text-white">{{ $prescriberName }}</p>
                                        <p class="font-mono text-[11px] text-sky-600 dark:text-cyan-400">{{ $rx->prescription_number }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <x-ui.badge :variant="$rx->status === 'send' ? 'primary' : ($rx->status === 'dispensed' ? 'verified' : 'warning')">
                                                {{ strtoupper((string) $rx->status) }}
                                            </x-ui.badge>
                                            @if (strtolower((string) $rx->priority) !== 'routine')
                                                <x-ui.badge variant="critical">{{ strtoupper((string) $rx->priority) }}</x-ui.badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-xs font-semibold tabular-nums text-slate-900 dark:text-white">
                                        {{ $countItem }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-xs font-semibold tabular-nums text-slate-900 dark:text-white">
                                        {{ $sumQtyFormatted }}
                                    </td>
                                    <td class="whitespace-nowrap py-3 pl-4 text-right">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                @click="openRxDetail(@js($rxPayload))"
                                                class="cursor-pointer rounded-lg border border-sky-300 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50 dark:border-cyan-500/40 dark:text-cyan-300 dark:hover:bg-cyan-500/10"
                                            >
                                                Detail
                                            </button>
                                            <button
                                                type="button"
                                                @click="openFhirJson('{{ route('dokter.pharmacy.prescriptions.fhir', $rx) }}', 'HL7 FHIR R4 — MedicationRequest Bundle (SATUSEHAT KFA)')"
                                                class="cursor-pointer rounded-lg border border-slate-300 px-2 py-1 font-mono text-[11px] text-slate-600 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
                                            >
                                                FHIR JSON
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-8 text-center text-xs text-slate-500">
                                        Belum ada resep obat pada kunjungan ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        </div>

        {{-- Right Sticky Panel: Latest Vitals --}}
        <div class="lg:col-span-4">
            <div class="lg:sticky lg:top-20">
                <x-ui.card title="Tanda Vital Terbaru">
                    <x-slot:actions>
                        <a href="{{ route('perawat.clinical.observations.index', $encounter) }}" class="text-xs font-medium text-sky-600 hover:underline dark:text-cyan-400">+ Input</a>
                    </x-slot:actions>
                    <div class="space-y-2.5">
                        @forelse ($latestVitals as $obs)
                            @php
                                $isCritical = in_array(strtoupper((string) $obs->interpretation), ['HH', 'LL', 'CRITICAL'], true);
                            @endphp
                            <div @class([
                                'flex items-center justify-between rounded-xl px-3 py-2 text-xs',
                                'border border-rose-200 bg-rose-50 dark:border-rose-500/30 dark:bg-rose-500/10' => $isCritical,
                                'bg-slate-50 dark:bg-slate-800/60' => ! $isCritical,
                            ])>
                                <div class="min-w-0 pr-2">
                                    <p class="truncate font-medium text-slate-700 dark:text-slate-200">{{ $obs->display_name }}</p>
                                    @if ($obs->effective_at)
                                        <p class="font-mono text-[10px] tabular-nums text-slate-400">{{ $obs->effective_at->format('d M H:i') }}</p>
                                    @endif
                                </div>
                                <span @class([
                                    'shrink-0 font-mono font-semibold tabular-nums',
                                    'text-rose-700 dark:text-rose-300' => $isCritical,
                                    'text-slate-900 dark:text-white' => ! $isCritical,
                                ])>
                                    {{ $obs->value_numeric !== null ? $obs->value_numeric : $obs->value_string }} {{ $obs->unit }}
                                </span>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500">Belum ada data tanda vital.</p>
                        @endforelse
                    </div>
                </x-ui.card>
            </div>
        </div>
    </div>

    {{-- Modal: Detail CPPT (SOAP) --}}
    <div
        x-show="detailModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
    >
        <div @click="detailModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Detail CPPT (SOAP)</h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400" x-show="selectedNote">
                        <span class="font-mono tabular-nums" x-text="selectedNote ? (selectedNote.date + ' ' + selectedNote.time + ' WIB') : ''"></span>
                        • <span class="font-medium text-slate-700 dark:text-slate-200" x-text="selectedNote?.author"></span>
                        (<span x-text="selectedNote?.profession"></span>)
                    </p>
                </div>
                <button
                    type="button"
                    @click="detailModalOpen = false"
                    class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white"
                >
                    Tutup (ESC)
                </button>
            </div>

            <div class="max-h-[75vh] space-y-4 overflow-y-auto p-5" x-show="selectedNote">
                <template x-if="selectedNote?.verified">
                    <div class="flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
                        <span>Terverifikasi DPJP: <strong x-text="selectedNote?.verified_by || selectedNote?.author"></strong></span>
                        <span class="font-mono tabular-nums" x-text="selectedNote?.verified_at"></span>
                    </div>
                </template>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-cyan-400">S — Subjective</p>
                        <p class="mt-1.5 whitespace-pre-line text-sm text-slate-800 dark:text-slate-100" x-text="selectedNote?.subjective"></p>
                    </div>
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-cyan-400">O — Objective</p>
                        <p class="mt-1.5 whitespace-pre-line text-sm text-slate-800 dark:text-slate-100" x-text="selectedNote?.objective"></p>
                    </div>
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-cyan-400">A — Assessment</p>
                        <p class="mt-1.5 whitespace-pre-line text-sm text-slate-800 dark:text-slate-100" x-text="selectedNote?.assessment"></p>
                    </div>
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-xs font-semibold uppercase tracking-wide text-sky-700 dark:text-cyan-400">P — Plan</p>
                        <p class="mt-1.5 whitespace-pre-line text-sm text-slate-800 dark:text-slate-100" x-text="selectedNote?.plan"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: Create CPPT (SOAP) Baru --}}
    <div
        x-show="createSoapModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
    >
        <div @click="createSoapModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Tambah CPPT Baru (Format SOAP)</h3>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                        Pasien: {{ $encounter->patient->full_name }} • RM {{ $encounter->patient->mrn }} • {{ $encounter->class->value }}
                    </p>
                </div>
                <button
                    type="button"
                    @click="createSoapModalOpen = false"
                    class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white"
                >
                    Tutup (ESC)
                </button>
            </div>

            <form method="POST" action="{{ route('dokter.clinical.soap.store', $encounter) }}" class="max-h-[80vh] space-y-4 overflow-y-auto p-5">
                @csrf

                @if ($errors->any())
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold text-sky-700 dark:text-cyan-400">S — Subjective *</label>
                        <textarea name="subjective" rows="4" required placeholder="Keluhan utama & anamnesis pasien..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('subjective') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-sky-700 dark:text-cyan-400">O — Objective</label>
                        <textarea name="objective" rows="4" placeholder="Pemeriksaan fisik & penunjang..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('objective') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-sky-700 dark:text-cyan-400">A — Assessment *</label>
                        <textarea name="assessment" rows="4" required placeholder="Diagnosis kerja / evaluasi klinis..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('assessment') }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-sky-700 dark:text-cyan-400">P — Plan *</label>
                        <textarea name="plan" rows="4" required placeholder="Terapi, rencana tindakan, edukasi..." class="mt-1 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm dark:border-slate-700 dark:bg-slate-950/60 dark:text-white">{{ old('plan') }}</textarea>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <button
                        type="button"
                        @click="createSoapModalOpen = false"
                        class="cursor-pointer rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Batal
                    </button>
                    <x-ui.button type="submit" variant="primary">Simpan &amp; Tandatangani CPPT</x-ui.button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Buat Resep Baru (Dokter, Status: SEND) --}}
    @if (auth()->user()?->hasRole(['dokter', 'admin']))
        <div
            x-show="createRxModalOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
        >
            <div @click="createRxModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
            <div class="relative z-10 w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Buat Resep Elektronik Baru</h3>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Pasien: {{ $encounter->patient->full_name }} • RM {{ $encounter->patient->mrn }} • Status pengiriman: <strong class="font-mono text-sky-600 dark:text-cyan-400">SEND</strong>
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="createRxModalOpen = false"
                        class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white"
                    >
                        Tutup (ESC)
                    </button>
                </div>

                <form method="POST" action="{{ route('dokter.pharmacy.prescriptions.store') }}" class="max-h-[82vh] space-y-4 overflow-y-auto p-5">
                    @csrf
                    <input type="hidden" name="encounter_id" value="{{ $encounter->id }}">
                    <input type="hidden" name="patient_id" value="{{ $encounter->patient_id }}">

                    @if ($errors->has('items'))
                        <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
                            {{ $errors->first('items') }}
                        </div>
                    @endif

                    {{-- Mode Selector: Obat Tunggal vs Obat Racikan (SATUSEHAT NC vs SD/EP) --}}
                    <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100/80 p-1 text-xs dark:border-slate-800 dark:bg-slate-950/60">
                        <button
                            type="button"
                            @click="rxMode = 'single'; rxDraftError = ''"
                            :class="rxMode === 'single' ? 'bg-white text-sky-700 shadow-xs dark:bg-slate-800 dark:text-cyan-300' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'"
                            class="cursor-pointer rounded-lg px-3 py-1.5 font-semibold transition"
                        >
                            Obat Tunggal (Non-Racikan / NC)
                        </button>
                        <button
                            type="button"
                            @click="rxMode = 'compound'; rxSelectedMed = null; rxDraftError = ''"
                            :class="rxMode === 'compound' ? 'bg-white text-sky-700 shadow-xs dark:bg-slate-800 dark:text-cyan-300' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'"
                            class="cursor-pointer rounded-lg px-3 py-1.5 font-semibold transition"
                        >
                            Obat Racikan (Compound / SD-EP)
                        </button>
                    </div>

                    {{-- Step 1: Cari Obat dengan Kata Kunci + Enter --}}
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/40">
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-200">
                            <span x-show="rxMode === 'single'">1. Cari Obat (ketik kata kunci lalu tekan <kbd class="rounded border border-slate-300 bg-white px-1.5 py-0.5 font-mono text-[10px] dark:border-slate-700 dark:bg-slate-800">Enter</kbd>)</span>
                            <span x-show="rxMode === 'compound'" x-cloak>1. Cari &amp; Tambahkan Bahan Racikan KFA (ketik kata kunci lalu tekan <kbd class="rounded border border-slate-300 bg-white px-1.5 py-0.5 font-mono text-[10px] dark:border-slate-700 dark:bg-slate-800">Enter</kbd>)</span>
                        </label>
                        <div class="mt-1.5 flex gap-2">
                            <input
                                type="text"
                                x-model="rxSearchQuery"
                                @keydown.enter.prevent="searchMedications()"
                                placeholder="Ketik nama obat / zat aktif / kode KFA lalu tekan Enter..."
                                class="block min-h-[42px] flex-1 rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder-slate-400 focus:border-sky-500 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white"
                            >
                            <button
                                type="button"
                                @click="searchMedications()"
                                class="cursor-pointer rounded-xl border border-sky-300 bg-sky-50 px-4 text-xs font-semibold text-sky-700 hover:bg-sky-100 dark:border-cyan-500/40 dark:bg-cyan-500/10 dark:text-cyan-300"
                            >
                                <span x-show="!rxSearching">Cari</span>
                                <span x-show="rxSearching" x-cloak>Mencari...</span>
                            </button>
                        </div>

                        {{-- Hasil Pencarian Muncul Setelah Tekan Enter --}}
                        <div x-show="rxHasSearched" x-cloak class="mt-3">
                            <template x-if="rxResults.length === 0">
                                <p class="rounded-lg bg-white px-3 py-2 text-xs text-slate-500 dark:bg-slate-900">
                                    Obat dengan kata kunci "<span class="font-semibold" x-text="rxSearchQuery"></span>" tidak ditemukan.
                                </p>
                            </template>

                            <template x-if="rxResults.length > 0">
                                <div class="max-h-44 divide-y divide-slate-200 overflow-y-auto rounded-xl border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-700 dark:bg-slate-900">
                                    <template x-for="med in rxResults" :key="med.id">
                                        <div class="flex items-center justify-between gap-2 px-3 py-2 text-xs hover:bg-sky-50/60 dark:hover:bg-slate-800/70">
                                            <div>
                                                <p class="font-semibold text-slate-900 dark:text-white" x-text="med.name"></p>
                                                <p class="font-mono text-[11px] text-slate-500">
                                                    <span x-text="med.substance_code || '-'"></span>
                                                    <template x-if="med.kfa_code">
                                                        <span> • KFA: <span x-text="med.kfa_code"></span></span>
                                                    </template>
                                                    <template x-if="med.is_high_alert">
                                                        <span class="ml-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">HIGH ALERT</span>
                                                    </template>
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                @click="selectMedication(med)"
                                                class="cursor-pointer rounded-lg bg-sky-600 px-3 py-1 text-xs font-semibold text-white hover:bg-sky-500 dark:bg-cyan-500 dark:text-slate-950"
                                            >
                                                <span x-text="rxMode === 'compound' ? '+ Bahan' : 'Pilih'"></span>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Step 2A: Obat Tunggal (Non-Racikan) --}}
                    <div x-show="rxMode === 'single' && rxSelectedMed !== null" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/60 p-4 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-sky-900 dark:text-cyan-200">
                                2. Obat Dipilih: <span class="underline" x-text="rxSelectedMed?.name"></span>
                            </p>
                            <button type="button" @click="rxSelectedMed = null" class="cursor-pointer text-[11px] text-slate-500 hover:text-rose-600">
                                Ganti Obat
                            </button>
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Dosis *</label>
                                <input type="text" x-model="rxDraft.dose" placeholder="mis. 500 mg" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Frekuensi *</label>
                                <input type="text" x-model="rxDraft.frequency" placeholder="mis. 3x/hari atau tiap 8 jam" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Jumlah &amp; Satuan (FHIR) *</label>
                                <div class="mt-1 flex gap-1.5">
                                    <input type="number" min="1" step="1" x-model="rxDraft.qty" class="block min-h-[40px] w-20 rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <select x-model="rxDraft.dosage_form" class="block min-h-[40px] flex-1 rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                        @foreach ($drugForms as $formOption)
                                            <option value="{{ $formOption->value }}">{{ $formOption->value }} — {{ $formOption->labelId() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Rute Pemberian (WHO ATC)</label>
                                <select x-model="rxDraft.route" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    @foreach ($medicationRoutes as $routeOption)
                                        <option value="{{ $routeOption->value }}">{{ $routeOption->labelId() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Waktu Minum (FHIR Timing)</label>
                                <select x-model="rxDraft.timing_when" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <option value="">Otomatis / Tidak spesifik</option>
                                    <option value="PC">PC — Sesudah Makan</option>
                                    <option value="AC">AC — Sebelum Makan</option>
                                    <option value="C">C — Bersama Makan</option>
                                    <option value="HS">HS — Sebelum Tidur</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Durasi &amp; Iterasi (Repeats)</label>
                                <div class="mt-1 flex gap-1.5">
                                    <input type="text" x-model="rxDraft.duration" placeholder="mis. 7 hari" class="block min-h-[40px] flex-1 rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <input type="number" min="0" max="12" x-model="rxDraft.repeats_allowed" title="Jumlah iterasi/pengulangan resep" placeholder="Iter" class="block min-h-[40px] w-16 rounded-xl border border-slate-300 bg-white px-2 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Aturan Pakai Pasien (opsional)</label>
                                <input type="text" x-model="rxDraft.instructions" placeholder="mis. Diminum 3x sehari selama 7 hari, sampai habis" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div class="flex items-end pb-1">
                                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" x-model="rxDraft.until_finished" class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                    <span>Sampai habis (SNOMED)</span>
                                </label>
                            </div>
                        </div>

                        <p x-show="rxDraftError" x-text="rxDraftError" class="mt-2 text-xs font-medium text-rose-600 dark:text-rose-400"></p>

                        <div class="mt-3 flex justify-end">
                            <button
                                type="button"
                                @click="addMedicationItem()"
                                class="cursor-pointer rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-500 dark:bg-cyan-500 dark:text-slate-950"
                            >
                                + Tambahkan ke Daftar Resep
                            </button>
                        </div>
                    </div>

                    {{-- Step 2B: Obat Racikan (Compound SD / EP) --}}
                    <div x-show="rxMode === 'compound'" x-cloak class="rounded-xl border border-sky-200 bg-sky-50/60 p-4 dark:border-cyan-500/30 dark:bg-cyan-500/10">
                        <p class="text-xs font-semibold text-sky-900 dark:text-cyan-200">
                            2. Form Obat Racikan (SATUSEHAT Contained Medication)
                        </p>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Nama Racikan *</label>
                                <input type="text" x-model="rxCompound.name" placeholder="mis. Kapsul Demam Racikan" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Kode Racikan RS (opsional)</label>
                                <input type="text" x-model="rxCompound.code" placeholder="mis. AB001" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 font-mono text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Tipe Racikan (FHIR)</label>
                                <select x-model="rxCompound.medication_type" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <option value="SD">SD — Gives of such doses (dtd)</option>
                                    <option value="EP">EP — Divided into equal parts</option>
                                </select>
                            </div>
                        </div>

                        {{-- Daftar Bahan Racikan (Ingredients) --}}
                        <div class="mt-3 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                                Komposisi Bahan Racikan (<span x-text="rxCompound.ingredients.length"></span> bahan)
                            </p>
                            <template x-if="rxCompound.ingredients.length === 0">
                                <p class="mt-1.5 text-xs text-slate-400">Cari bahan obat di langkah 1, lalu klik <strong>+ Bahan</strong>.</p>
                            </template>
                            <div class="mt-2 space-y-2">
                                <template x-for="(ing, iIdx) in rxCompound.ingredients" :key="ing.medication_id">
                                    <div class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200/80 bg-slate-50/70 px-2.5 py-1.5 text-xs dark:border-slate-800 dark:bg-slate-950/40">
                                        <div class="min-w-[160px] flex-1">
                                            <span class="font-medium text-slate-900 dark:text-white" x-text="ing.name"></span>
                                            <template x-if="ing.kfa_code">
                                                <span class="ml-1 font-mono text-[10px] text-slate-500">KFA: <span x-text="ing.kfa_code"></span></span>
                                            </template>
                                        </div>
                                        <input type="number" min="0.01" step="any" x-model="ing.qty" class="w-20 rounded-lg border border-slate-300 bg-white px-2 py-1 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                        <select x-model="ing.uom" class="rounded-lg border border-slate-300 bg-white px-2 py-1 font-mono text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                            <option value="mg">mg</option>
                                            <option value="g">g</option>
                                            <option value="ug">ug (mcg)</option>
                                            <option value="mL">mL</option>
                                            <option value="TAB">TAB</option>
                                            <option value="CAP">CAP</option>
                                        </select>
                                        <button type="button" @click="removeCompoundIngredient(iIdx)" class="cursor-pointer text-rose-600 hover:underline dark:text-rose-400">Hapus</button>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Dosis per Minum *</label>
                                <input type="text" x-model="rxCompound.dose" placeholder="mis. 1 CAP" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Frekuensi *</label>
                                <input type="text" x-model="rxCompound.frequency" placeholder="mis. 3x1" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Jumlah &amp; Sediaan Jadi *</label>
                                <div class="mt-1 flex gap-1.5">
                                    <input type="number" min="1" step="1" x-model="rxCompound.qty" class="block min-h-[40px] w-20 rounded-xl border border-slate-300 bg-white px-2.5 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <select x-model="rxCompound.dosage_form" class="block min-h-[40px] flex-1 rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                        @foreach ($drugForms as $formOption)
                                            <option value="{{ $formOption->value }}">{{ $formOption->value }} — {{ $formOption->labelId() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Rute Pemberian (WHO ATC)</label>
                                <select x-model="rxCompound.route" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    @foreach ($medicationRoutes as $routeOption)
                                        <option value="{{ $routeOption->value }}">{{ $routeOption->labelId() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Waktu Minum (FHIR Timing)</label>
                                <select x-model="rxCompound.timing_when" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <option value="">Otomatis / Tidak spesifik</option>
                                    <option value="PC">PC — Sesudah Makan</option>
                                    <option value="AC">AC — Sebelum Makan</option>
                                    <option value="C">C — Bersama Makan</option>
                                    <option value="HS">HS — Sebelum Tidur</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Durasi &amp; Iterasi (Repeats)</label>
                                <div class="mt-1 flex gap-1.5">
                                    <input type="text" x-model="rxCompound.duration" placeholder="mis. 7 hari" class="block min-h-[40px] flex-1 rounded-xl border border-slate-300 bg-white px-2.5 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                    <input type="number" min="0" max="12" x-model="rxCompound.repeats_allowed" title="Jumlah iterasi/pengulangan resep" placeholder="Iter" class="block min-h-[40px] w-16 rounded-xl border border-slate-300 bg-white px-2 font-mono text-xs tabular-nums dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                </div>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-medium text-slate-700 dark:text-slate-300">Aturan Pakai Pasien</label>
                                <input type="text" x-model="rxCompound.instructions" placeholder="mis. Diminum 3x sehari selama 7 hari, sampai habis" class="mt-1 block min-h-[40px] w-full rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                            </div>
                            <div class="flex items-end pb-1">
                                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" x-model="rxCompound.until_finished" class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                    <span>Sampai habis (SNOMED)</span>
                                </label>
                            </div>
                        </div>

                        <p x-show="rxDraftError" x-text="rxDraftError" class="mt-2 text-xs font-medium text-rose-600 dark:text-rose-400"></p>

                        <div class="mt-3 flex justify-end">
                            <button
                                type="button"
                                @click="addCompoundItem()"
                                class="cursor-pointer rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-500 dark:bg-cyan-500 dark:text-slate-950"
                            >
                                + Tambahkan Racikan ke Daftar Resep
                            </button>
                        </div>
                    </div>

                    {{-- Step 3: Daftar Obat yang Akan Dikirim --}}
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                                3. Daftar Obat dalam Resep (<span x-text="rxItems.length"></span> item)
                            </p>
                            <div class="flex flex-wrap items-center gap-3 text-xs">
                                <div class="flex items-center gap-1.5">
                                    <label class="text-slate-500">Kategori (FHIR):</label>
                                    <select name="category" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                        <option value="outpatient" @selected(strtoupper($encounter->class->value) !== 'RI')>Outpatient</option>
                                        <option value="inpatient" @selected(strtoupper($encounter->class->value) === 'RI')>Inpatient</option>
                                        <option value="community">Community</option>
                                        <option value="discharge">Discharge</option>
                                    </select>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <label class="text-slate-500">Prioritas:</label>
                                    <select name="priority" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-white">
                                        <option value="routine">ROUTINE</option>
                                        <option value="urgent">URGENT</option>
                                        <option value="stat">STAT (Cito)</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                            <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                                <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                                    <tr>
                                        <th class="px-3 py-2">Obat</th>
                                        <th class="px-3 py-2">Dosis</th>
                                        <th class="px-3 py-2">Frekuensi</th>
                                        <th class="px-3 py-2 text-right">Jumlah</th>
                                        <th class="px-3 py-2 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                                    <template x-if="rxItems.length === 0">
                                        <tr>
                                            <td colspan="5" class="px-3 py-5 text-center text-slate-400">
                                                Belum ada obat ditambahkan. Cari obat di atas, tekan Enter, lalu klik Pilih.
                                            </td>
                                        </tr>
                                    </template>
                                    <template x-for="(item, idx) in rxItems" :key="idx">
                                        <tr>
                                            <td class="px-3 py-2 font-medium text-slate-900 dark:text-white">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span x-text="item.name"></span>
                                                    <template x-if="item.is_compound">
                                                        <span class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-300" x-text="'RACIKAN ' + item.medication_type"></span>
                                                    </template>
                                                </div>
                                                <template x-if="item.is_compound && item.ingredients.length > 0">
                                                    <p class="mt-0.5 text-[11px] font-normal text-slate-500 dark:text-slate-400" x-text="item.ingredients.map((i) => `${i.name} ${i.qty} ${i.uom}`).join(' + ')"></p>
                                                </template>
                                                <template x-if="item.medication_id">
                                                    <input type="hidden" :name="`items[${idx}][medication_id]`" :value="item.medication_id">
                                                </template>
                                                <input type="hidden" :name="`items[${idx}][is_compound]`" :value="item.is_compound ? 1 : 0">
                                                <template x-if="item.is_compound">
                                                    <div>
                                                        <input type="hidden" :name="`items[${idx}][compound_name]`" :value="item.compound_name">
                                                        <input type="hidden" :name="`items[${idx}][compound_code]`" :value="item.compound_code">
                                                        <input type="hidden" :name="`items[${idx}][medication_type]`" :value="item.medication_type">
                                                        <template x-for="(ing, iIdx) in item.ingredients" :key="iIdx">
                                                            <div>
                                                                <input type="hidden" :name="`items[${idx}][ingredients][${iIdx}][medication_id]`" :value="ing.medication_id">
                                                                <input type="hidden" :name="`items[${idx}][ingredients][${iIdx}][qty]`" :value="ing.qty">
                                                                <input type="hidden" :name="`items[${idx}][ingredients][${iIdx}][uom]`" :value="ing.uom">
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>
                                                <input type="hidden" :name="`items[${idx}][dose]`" :value="item.dose">
                                                <input type="hidden" :name="`items[${idx}][route]`" :value="item.route">
                                                <input type="hidden" :name="`items[${idx}][frequency]`" :value="item.frequency">
                                                <template x-if="item.timing_when">
                                                    <input type="hidden" :name="`items[${idx}][timing_when]`" :value="item.timing_when">
                                                </template>
                                                <input type="hidden" :name="`items[${idx}][until_finished]`" :value="item.until_finished ? 1 : 0">
                                                <input type="hidden" :name="`items[${idx}][duration]`" :value="item.duration">
                                                <input type="hidden" :name="`items[${idx}][instructions]`" :value="item.instructions">
                                                <input type="hidden" :name="`items[${idx}][qty]`" :value="item.qty">
                                                <input type="hidden" :name="`items[${idx}][dosage_form]`" :value="item.dosage_form">
                                                <input type="hidden" :name="`items[${idx}][repeats_allowed]`" :value="item.repeats_allowed">
                                                <input type="hidden" :name="`items[${idx}][dispense_interval_days]`" :value="item.dispense_interval_days">
                                            </td>
                                            <td class="px-3 py-2">
                                                <span x-text="item.dose"></span>
                                                <span class="ml-1 rounded bg-slate-100 px-1 font-mono text-[10px] text-slate-500 dark:bg-slate-800" x-text="item.route"></span>
                                            </td>
                                            <td class="px-3 py-2">
                                                <span x-text="item.frequency"></span>
                                                <template x-if="item.instructions">
                                                    <span class="text-slate-400"> (<span x-text="item.instructions"></span>)</span>
                                                </template>
                                            </td>
                                            <td class="px-3 py-2 text-right font-mono font-semibold tabular-nums">
                                                <span x-text="item.qty"></span>
                                                <span class="ml-0.5 text-[10px] font-normal text-slate-500" x-text="item.dosage_form"></span>
                                            </td>
                                            <td class="px-3 py-2 text-right">
                                                <button type="button" @click="removeMedicationItem(idx)" class="cursor-pointer text-rose-600 hover:underline dark:text-rose-400">Hapus</button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <button
                            type="button"
                            @click="createRxModalOpen = false"
                            class="cursor-pointer rounded-xl border border-slate-300 px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="rxItems.length === 0"
                            class="cursor-pointer rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-500 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-cyan-500 dark:text-slate-950"
                        >
                            Kirim Resep (Status: SEND)
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: Detail Resep Elektronik --}}
    <div
        x-show="rxDetailModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
    >
        <div @click="rxDetailModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Detail Resep Elektronik</h3>
                        <span class="font-mono text-xs font-semibold text-sky-600 dark:text-cyan-400" x-text="selectedRx?.prescription_number"></span>
                        <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-semibold text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300" x-text="selectedRx?.status"></span>
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300" x-text="selectedRx?.priority"></span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        <span class="font-mono tabular-nums" x-text="(selectedRx?.date || '') + ' ' + (selectedRx?.time || '') + ' WIB'"></span>
                        • Pengirim: <strong class="text-slate-700 dark:text-slate-200" x-text="selectedRx?.prescriber"></strong>
                        • Kategori: <span class="font-mono" x-text="selectedRx?.category"></span>
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="if (selectedRx?.fhir_url) openFhirJson(selectedRx.fhir_url, 'HL7 FHIR R4 — MedicationRequest Bundle (SATUSEHAT KFA)')"
                        class="cursor-pointer rounded-lg border border-slate-300 px-2.5 py-1 font-mono text-[11px] text-slate-600 hover:border-sky-400 hover:text-sky-600 dark:border-slate-700 dark:text-slate-300"
                    >
                        FHIR JSON
                    </button>
                    <button
                        type="button"
                        @click="rxDetailModalOpen = false"
                        class="cursor-pointer rounded-lg px-2 py-1 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white"
                    >
                        Tutup (ESC)
                    </button>
                </div>
            </div>

            <div class="max-h-[75vh] space-y-4 overflow-y-auto p-5">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Count Item</p>
                        <p class="mt-0.5 font-mono text-sm font-semibold tabular-nums text-slate-900 dark:text-white" x-text="selectedRx?.count_item ?? 0"></p>
                    </div>
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Sum Item (Total Qty)</p>
                        <p class="mt-0.5 font-mono text-sm font-semibold tabular-nums text-slate-900 dark:text-white" x-text="selectedRx?.sum_item ?? 0"></p>
                    </div>
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Status</p>
                        <p class="mt-0.5 font-mono text-sm font-semibold text-sky-700 dark:text-cyan-300" x-text="selectedRx?.status"></p>
                    </div>
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3 py-2 dark:border-slate-800 dark:bg-slate-950/40">
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Kategori (FHIR)</p>
                        <p class="mt-0.5 font-mono text-sm font-semibold text-slate-900 dark:text-white" x-text="selectedRx?.category"></p>
                    </div>
                </div>

                <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-xs dark:divide-slate-800">
                        <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                            <tr>
                                <th class="px-3 py-2.5">Nama Obat / Racikan</th>
                                <th class="px-3 py-2.5">Dosis &amp; Rute</th>
                                <th class="px-3 py-2.5">Frekuensi &amp; Aturan</th>
                                <th class="px-3 py-2.5 text-right">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200/70 dark:divide-slate-800">
                            <template x-for="(item, idx) in (selectedRx?.items || [])" :key="idx">
                                <tr :class="item.is_stopped ? 'bg-rose-50/40 dark:bg-rose-500/5' : ''">
                                    <td class="px-3 py-2.5 align-top">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-semibold text-slate-900 dark:text-white" :class="item.is_stopped ? 'line-through opacity-70' : ''" x-text="item.name"></span>
                                            <template x-if="item.is_compound">
                                                <span class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-amber-800 dark:bg-amber-500/20 dark:text-amber-300" x-text="'RACIKAN ' + item.medication_type"></span>
                                            </template>
                                            <template x-if="item.compound_code">
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-600 dark:bg-slate-800 dark:text-slate-300" x-text="item.compound_code"></span>
                                            </template>
                                            <template x-if="item.is_high_alert">
                                                <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">HIGH ALERT</span>
                                            </template>
                                            <template x-if="item.is_stopped">
                                                <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 dark:bg-rose-500/20 dark:text-rose-300">STOPPED</span>
                                            </template>
                                        </div>
                                        <template x-if="item.is_compound && item.ingredients.length > 0">
                                            <ul class="mt-1.5 space-y-0.5 border-l-2 border-amber-300 pl-2 text-[11px] text-slate-600 dark:border-amber-500/40 dark:text-slate-300">
                                                <template x-for="(ing, iIdx) in item.ingredients" :key="iIdx">
                                                    <li>
                                                        <span x-text="ing.name"></span>
                                                        <span class="font-mono font-semibold tabular-nums" x-text="' — ' + ing.qty + ' ' + ing.uom"></span>
                                                        <template x-if="ing.kfa_code">
                                                            <span class="font-mono text-[10px] text-slate-400" x-text="' (KFA: ' + ing.kfa_code + ')'"></span>
                                                        </template>
                                                    </li>
                                                </template>
                                            </ul>
                                        </template>
                                        <template x-if="item.is_stopped && item.stop_reason">
                                            <p class="mt-1 text-[11px] text-rose-600 dark:text-rose-400" x-text="'Alasan stop: ' + item.stop_reason"></p>
                                        </template>
                                    </td>
                                    <td class="px-3 py-2.5 align-top text-slate-700 dark:text-slate-300">
                                        <p class="font-medium" x-text="item.dose"></p>
                                        <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400" x-text="item.route_label"></p>
                                    </td>
                                    <td class="px-3 py-2.5 align-top text-slate-700 dark:text-slate-300">
                                        <div class="flex flex-wrap items-center gap-1">
                                            <span class="font-medium" x-text="item.frequency"></span>
                                            <template x-if="item.timing_when">
                                                <span class="rounded bg-sky-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-sky-700 dark:bg-cyan-500/20 dark:text-cyan-300" x-text="item.timing_when"></span>
                                            </template>
                                            <template x-if="item.until_finished">
                                                <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300">Sampai habis</span>
                                            </template>
                                            <template x-if="item.repeats_allowed > 0">
                                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-600 dark:bg-slate-800 dark:text-slate-300" x-text="'Iter ' + item.repeats_allowed + 'x'"></span>
                                            </template>
                                        </div>
                                        <template x-if="item.duration">
                                            <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400" x-text="'Durasi: ' + item.duration"></p>
                                        </template>
                                        <template x-if="item.instructions">
                                            <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400" x-text="item.instructions"></p>
                                        </template>
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2.5 text-right align-top font-mono font-semibold tabular-nums text-slate-900 dark:text-white">
                                        <span x-text="item.qty"></span>
                                        <span class="ml-0.5 font-sans text-[11px] font-normal text-slate-500" x-text="item.dosage_form_label"></span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal: Preview HL7 FHIR R4 JSON (CPPT Composition / MedicationRequest Bundle) --}}
    <div x-show="rxFhirModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
        <div @click="rxFhirModalOpen = false" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"></div>
        <div class="relative z-10 w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-800">
                <h3 class="text-sm font-semibold text-slate-900 dark:text-white" x-text="rxFhirModalTitle"></h3>
                <button type="button" @click="rxFhirModalOpen = false" class="cursor-pointer text-xs text-slate-500 hover:text-slate-900 dark:hover:text-white">Tutup (ESC)</button>
            </div>
            <pre class="max-h-[75vh] overflow-auto bg-slate-950 p-4 font-mono text-xs text-cyan-300" x-text="rxFhirPreview"></pre>
        </div>
    </div>
</div>
@endsection
