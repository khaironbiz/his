<?php

declare(strict_types=1);

use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\PrescriptionClarification;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

it('supports compound prescriptions, per-item review, clarification, high-alert double-check, and PIN-verified stop-medication', function (): void {
    Event::fake([MedicationDispensed::class]);

    $tenant = Tenant::query()->create(['code' => 'RS-PHARM', 'name' => 'RS Farmasi', 'subdomain' => 'pharm', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.farhan');
    $pharmacist1 = setupClinicalActor($tenant, 'apoteker', 'apt.dewi');
    $pharmacist2 = setupClinicalActor($tenant, 'apoteker', 'apt.bima');

    [$encounter, $patient, $insulin, $pcm] = TenantContext::run($tenant->id, function (): array {
        $patient = Patient::query()->create(['mrn' => 'RM-5001', 'full_name' => 'Rudi Hartono', 'gender' => 'male']);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-5001', 'class' => 'RI']);
        $insulin = Medication::query()->create(['name' => 'Insulin Glargine', 'substance_code' => 'INSULIN', 'is_high_alert' => true]);
        $pcm = Medication::query()->create(['name' => 'Paracetamol 500mg', 'substance_code' => 'PARACETAMOL', 'is_high_alert' => false]);

        return [$encounter, $patient, $insulin, $pcm];
    });

    // 1. Doctor prescribes High-Alert drug + Compound (Racikan) item
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.pharmacy.prescriptions.store'), [
            'encounter_id' => $encounter->id,
            'patient_id' => $patient->id,
            'items' => [
                ['medication_id' => $insulin->id, 'qty' => 1, 'dose' => '10 IU', 'frequency' => '1x1 malam'],
                [
                    'is_compound' => true,
                    'compound_name' => 'Puyer Demam Anak',
                    'qty' => 10,
                    'ingredients' => [
                        ['medication_id' => $pcm->id, 'qty' => 250, 'uom' => 'mg'],
                    ],
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $rx = TenantContext::run($tenant->id, fn () => MedicationRequest::query()->with('items.ingredients')->firstOrFail());
    expect($rx->status)->toBe('send')
        ->and($rx->items)->toHaveCount(2);

    $highAlertItem = $rx->items->firstWhere('is_high_alert', true);
    $compoundItem = $rx->items->firstWhere('is_compound', true);
    expect($compoundItem->ingredients)->toHaveCount(1);

    // 2. Pharmacist per-item review & clarification request -> Doctor responds
    $this->actingAs($pharmacist1)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('apoteker.pharmacy.reviews.store', $highAlertItem), [
            'admin_ok' => true, 'pharmaceutical_ok' => true, 'clinical_ok' => true,
        ])
        ->assertRedirect(route('apoteker.pharmacy.queue.index'));

    $this->actingAs($pharmacist1)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('apoteker.pharmacy.clarifications.store', $compoundItem), [
            'proposed_change' => 'Substitusi ke sediaan sirup 120mg/5mL',
        ])
        ->assertRedirect(route('apoteker.pharmacy.queue.index'));

    $clarification = TenantContext::run($tenant->id, fn () => PrescriptionClarification::query()->firstOrFail());

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.pharmacy.clarifications.respond', $clarification), [
            'status' => 'approved', 'doctor_response' => 'Setuju substitusi sirup',
        ])
        ->assertSessionHasNoErrors();

    // 3. High-Alert dispense FAILS without a different second checker
    $this->actingAs($pharmacist1)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('apoteker.pharmacy.dispenses.store', $rx), [
            'double_check_by' => $pharmacist1->id,
        ])
        ->assertSessionHasErrors('double_check_by');

    // 4. High-Alert dispense SUCCEEDS with second pharmacist & dispatches MedicationDispensed
    $this->actingAs($pharmacist1)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('apoteker.pharmacy.dispenses.store', $rx), [
            'double_check_by' => $pharmacist2->id,
        ])
        ->assertRedirect(route('apoteker.pharmacy.queue.index'));

    Event::assertDispatched(MedicationDispensed::class);

    // 5. Stop-Medication fails with wrong PIN, succeeds with valid PIN
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.pharmacy.items.stop', $highAlertItem), [
            'pin' => '000999', 'stop_reason' => 'Hipoglikemia',
        ])
        ->assertSessionHasErrors('pin');

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.pharmacy.items.stop', $highAlertItem), [
            'pin' => '849201', 'stop_reason' => 'Hipoglikemia',
        ])
        ->assertSessionHasNoErrors();

    TenantContext::run($tenant->id, function () use ($highAlertItem): void {
        expect($highAlertItem->fresh()->isStopped())->toBeTrue();
    });
});

it('allows doctor to search medications by keyword, create prescription with status send, and view it in encounter workspace', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-RX-UI', 'name' => 'RS Resep UI', 'subdomain' => 'rx-ui', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.resep');
    $nurse = setupClinicalActor($tenant, 'perawat', 'ns.resep');

    [$encounter, $patient, $pcm, $conditionId] = TenantContext::run($tenant->id, function () use ($tenant): array {
        $patient = Patient::query()->create(['mrn' => 'RM-7001', 'full_name' => 'Andi Wijaya', 'gender' => 'male']);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-7001', 'class' => 'RJ']);
        $conditionId = (string) Str::uuid();
        DB::table(SchemaTable::name('clinical.conditions'))->insert([
            'id' => $conditionId,
            'tenant_id' => $tenant->id,
            'encounter_id' => $encounter->id,
            'patient_id' => $patient->id,
            'code' => 'A01.0',
            'display' => 'Demam Tifoid',
            'type' => 'primary',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pcm = Medication::query()->create([
            'name' => 'Paracetamol 500mg Tablet',
            'substance_code' => 'PARACETAMOL',
            'kfa_code' => '93001234',
            'is_high_alert' => false,
        ]);
        Medication::query()->create([
            'name' => 'Metformin 500mg Tablet',
            'substance_code' => 'METFORMIN',
            'kfa_code' => '93009999',
            'is_high_alert' => false,
        ]);

        return [$encounter, $patient, $pcm, $conditionId];
    });

    // 1. Keyword search returns matching medication only
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->getJson(route('dokter.pharmacy.medications.search', ['q' => 'para']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Paracetamol 500mg Tablet');

    // Non-doctor (nurse) cannot access doctor medication search endpoint
    $this->actingAs($nurse)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->getJson(route('dokter.pharmacy.medications.search', ['q' => 'para']))
        ->assertForbidden();

    // 2. Doctor submits prescription -> saved with status 'send' + FHIR dosage fields
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.pharmacy.prescriptions.store'), [
            'encounter_id' => $encounter->id,
            'patient_id' => $patient->id,
            'priority' => 'routine',
            'items' => [
                [
                    'medication_id' => $pcm->id,
                    'dose' => '500 mg',
                    'route' => 'O',
                    'frequency' => '3x1',
                    'duration' => '5 hari',
                    'instructions' => 'Sesudah makan, sampai habis',
                    'qty' => 10,
                    'dosage_form' => 'TAB',
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $rx = TenantContext::run($tenant->id, fn () => MedicationRequest::query()->with('items')->firstOrFail());
    expect($rx->status)->toBe('send')
        ->and($rx->items->first()->dose)->toBe('500 mg')
        ->and($rx->items->first()->route)->toBe('O')
        ->and($rx->items->first()->frequency)->toBe('3x1')
        ->and($rx->items->first()->duration)->toBe('5 hari')
        ->and($rx->items->first()->instructions)->toBe('Sesudah makan, sampai habis')
        ->and((float) $rx->items->first()->qty)->toBe(10.0);

    // 3. Encounter workspace displays the prescription summary table (Tanggal & Jam, Nama Pengirim, Status, Count Item, Sum Item, Detail modal)
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.show', $encounter))
        ->assertOk()
        ->assertSee('+ Buat Resep')
        ->assertSee('Nama Pengirim')
        ->assertSee('Count Item')
        ->assertSee('Sum Item')
        ->assertSee($doctor->name)
        ->assertSee($rx->prescription_number)
        ->assertSee('SEND')
        ->assertSee('Detail')
        ->assertSee('FHIR JSON')
        ->assertSee('Paracetamol 500mg Tablet')
        ->assertSee('500 mg')
        ->assertSee('Sesudah makan, sampai habis');

    // 4. Verify SATUSEHAT Kemenkes HL7 FHIR R4 MedicationRequest Bundle JSON endpoint
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.pharmacy.prescriptions.fhir', $rx))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/fhir+json')
        ->assertJsonPath('resourceType', 'Bundle')
        ->assertJsonPath('type', 'collection')
        ->assertJsonMissingPath('total')
        ->assertJsonCount(1, 'entry')
        ->assertJsonPath('entry.0.resource.resourceType', 'MedicationRequest')
        ->assertJsonPath('entry.0.resource.contained.0.resourceType', 'Medication')
        ->assertJsonPath('entry.0.resource.contained.0.form.coding.0.code', 'BS066')
        ->assertJsonPath('entry.0.resource.contained.0.ingredient.0.itemCodeableConcept.coding.0.code', '93001234')
        ->assertJsonPath('entry.0.resource.contained.0.extension.0.valueCodeableConcept.coding.0.code', 'NC')
        ->assertJsonPath('entry.0.resource.medicationReference.reference', '#ENC-7001-med001')
        ->assertJsonCount(2, 'entry.0.resource.identifier')
        ->assertJsonPath('entry.0.resource.status', 'active')
        ->assertJsonPath('entry.0.resource.intent', 'order')
        ->assertJsonPath('entry.0.resource.groupIdentifier.value', $rx->prescription_number)
        ->assertJsonPath('entry.0.resource.reasonReference.0.reference', 'Condition/'.$conditionId)
        ->assertJsonPath('entry.0.resource.reasonReference.0.display', 'Demam Tifoid')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.additionalInstruction.0.coding.0.code', '421984009')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.patientInstruction', 'Sesudah makan, sampai habis')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.timing.repeat.frequency', 3)
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.timing.repeat.when.0', 'PC')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.route.coding.0.system', 'http://www.whocc.no/atc')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.route.coding.0.code', 'O')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.doseAndRate.0.doseQuantity.value', 500)
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.doseAndRate.0.doseQuantity.unit', 'mg')
        ->assertJsonPath('entry.0.resource.dispenseRequest.dispenseInterval.value', 1)
        ->assertJsonPath('entry.0.resource.dispenseRequest.numberOfRepeatsAllowed', 0)
        ->assertJsonPath('entry.0.resource.dispenseRequest.quantity.system', 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm')
        ->assertJsonPath('entry.0.resource.dispenseRequest.quantity.code', 'TAB')
        ->assertJsonPath('entry.0.resource.dispenseRequest.quantity.unit', 'TAB')
        ->assertJsonPath('entry.0.resource.dispenseRequest.performer.reference', 'Organization/RS-RX-UI')
        ->assertJsonPath('entry.0.resource.dispenseRequest.expectedSupplyDuration.value', 5);
});

it('builds full SATUSEHAT Kemenkes compound MedicationRequest (SD, KFA ingredients, community, PC, until_finished, repeats, ihs_patient_id) and enforces tenant RLS', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-KEMKES-A', 'name' => 'RS Kemenkes A', 'subdomain' => 'kemkes-a', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-KEMKES-B', 'name' => 'RS Kemenkes B', 'subdomain' => 'kemkes-b', 'is_active' => true]);

    $doctorA = setupClinicalActor($tenantA, 'dokter', 'dr.kemkes.a');
    $doctorB = setupClinicalActor($tenantB, 'dokter', 'dr.kemkes.b');

    [$encounter, $patient, $pcm, $ctm, $conditionId] = TenantContext::run($tenantA->id, function () use ($tenantA): array {
        $patient = Patient::query()->create([
            'mrn' => 'RM-8001',
            'ihs_patient_id' => 'P10000000001',
            'full_name' => 'Budi Santoso',
            'gender' => 'male',
        ]);
        $encounter = Encounter::query()->create([
            'patient_id' => $patient->id,
            'encounter_number' => 'REG-8001',
            'class' => 'RJ',
        ]);
        $conditionId = (string) Str::uuid();
        DB::table(SchemaTable::name('clinical.conditions'))->insert([
            'id' => $conditionId,
            'tenant_id' => $tenantA->id,
            'encounter_id' => $encounter->id,
            'patient_id' => $patient->id,
            'code' => 'A01.0',
            'display' => 'Demam Tifoid',
            'type' => 'primary',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pcm = Medication::query()->create([
            'name' => 'Paracetamol',
            'substance_code' => 'PARACETAMOL',
            'kfa_code' => '91000101',
            'dosage_form' => 'CAP',
        ]);
        $ctm = Medication::query()->create([
            'name' => 'Chlorphenamine Maleate',
            'substance_code' => 'CHLORPHENAMINE',
            'kfa_code' => '91000861',
            'dosage_form' => 'CAP',
        ]);

        return [$encounter, $patient, $pcm, $ctm, $conditionId];
    });

    $this->actingAs($doctorA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('dokter.pharmacy.prescriptions.store'), [
            'encounter_id' => $encounter->id,
            'patient_id' => $patient->id,
            'priority' => 'routine',
            'category' => 'community',
            'items' => [
                [
                    'is_compound' => true,
                    'compound_name' => 'Kapsul Demam Racikan',
                    'compound_code' => 'AB001',
                    'medication_type' => 'SD',
                    'dosage_form' => 'CAP',
                    'dose' => '1 CAP',
                    'route' => 'O',
                    'frequency' => '3x1',
                    'timing_when' => 'PC',
                    'until_finished' => true,
                    'duration' => '7 hari',
                    'instructions' => 'Diminum 3x sehari selama 7 hari, sampai habis',
                    'qty' => 21,
                    'dispense_interval_days' => 1,
                    'repeats_allowed' => 1,
                    'validity_start' => '2026-12-06T04:01:00+00:00',
                    'validity_end' => '2026-12-13T04:01:00+00:00',
                    'ingredients' => [
                        ['medication_id' => $pcm->id, 'qty' => 500, 'uom' => 'mg'],
                        ['medication_id' => $ctm->id, 'qty' => 4, 'uom' => 'ug'],
                    ],
                ],
                [
                    'medication_id' => $pcm->id,
                    'dosage_form' => 'TAB',
                    'dose' => '500 mg',
                    'route' => 'O',
                    'frequency' => 'tiap 8 jam',
                    'qty' => 10,
                ],
            ],
        ])
        ->assertSessionHasNoErrors();

    $rx = TenantContext::run($tenantA->id, fn () => MedicationRequest::query()->with('items.ingredients')->firstOrFail());
    $compoundItem = $rx->items->firstWhere('is_compound', true);
    expect($rx->category)->toBe('community')
        ->and($compoundItem->compound_code)->toBe('AB001')
        ->and($compoundItem->ingredients->pluck('uom')->all())->toBe(['mg', 'ug']);

    // Verify exact SATUSEHAT Kemenkes FHIR JSON output
    $fhirResponse = $this->actingAs($doctorA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('dokter.pharmacy.prescriptions.fhir', $rx))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/fhir+json');

    $entries = collect($fhirResponse->json('entry'));
    $compoundResource = $entries->first(
        static fn (array $e): bool => data_get($e, 'resource.contained.0.extension.0.valueCodeableConcept.coding.0.code') === 'SD'
    )['resource'] ?? null;
    $hourlyResource = $entries->first(
        static fn (array $e): bool => data_get($e, 'resource.contained.0.extension.0.valueCodeableConcept.coding.0.code') === 'NC'
    )['resource'] ?? null;

    expect($compoundResource)->not->toBeNull()
        ->and(data_get($compoundResource, 'contained.0.identifier.0.value'))->toBe('AB001')
        ->and(data_get($compoundResource, 'contained.0.form.coding.0.code'))->toBe('BS019')
        ->and(data_get($compoundResource, 'contained.0.ingredient.0.itemCodeableConcept.coding.0.code'))->toBe('91000101')
        ->and(data_get($compoundResource, 'contained.0.ingredient.0.strength.numerator.value'))->toEqual(500)
        ->and(data_get($compoundResource, 'contained.0.ingredient.0.strength.numerator.code'))->toBe('mg')
        ->and(data_get($compoundResource, 'contained.0.ingredient.0.strength.denominator.code'))->toBe('CAP')
        ->and(data_get($compoundResource, 'contained.0.ingredient.1.itemCodeableConcept.coding.0.code'))->toBe('91000861')
        ->and(data_get($compoundResource, 'contained.0.ingredient.1.strength.numerator.value'))->toEqual(4)
        ->and(data_get($compoundResource, 'contained.0.ingredient.1.strength.numerator.code'))->toBe('ug')
        ->and(data_get($compoundResource, 'contained.0.extension.0.valueCodeableConcept.coding.0.code'))->toBe('SD')
        ->and(data_get($compoundResource, 'contained.0.extension.0.valueCodeableConcept.coding.0.display'))->toBe('Gives of such doses')
        ->and(data_get($compoundResource, 'category.0.coding.0.code'))->toBe('community')
        ->and(data_get($compoundResource, 'category.0.coding.0.display'))->toBe('Community')
        ->and(data_get($compoundResource, 'subject.reference'))->toBe('Patient/P10000000001')
        ->and(data_get($compoundResource, 'reasonReference.0.reference'))->toBe('Condition/'.$conditionId)
        ->and(data_get($compoundResource, 'dosageInstruction.0.additionalInstruction.0.coding.0.code'))->toBe('421984009')
        ->and(data_get($compoundResource, 'dosageInstruction.0.timing.repeat.frequency'))->toBe(3)
        ->and(data_get($compoundResource, 'dosageInstruction.0.timing.repeat.period'))->toBe(1)
        ->and(data_get($compoundResource, 'dosageInstruction.0.timing.repeat.periodUnit'))->toBe('d')
        ->and(data_get($compoundResource, 'dosageInstruction.0.timing.repeat.when.0'))->toBe('PC')
        ->and(data_get($compoundResource, 'dosageInstruction.0.route.coding.0.system'))->toBe('http://www.whocc.no/atc')
        ->and(data_get($compoundResource, 'dosageInstruction.0.route.coding.0.code'))->toBe('O')
        ->and(data_get($compoundResource, 'dosageInstruction.0.doseAndRate.0.doseQuantity.value'))->toEqual(1)
        ->and(data_get($compoundResource, 'dosageInstruction.0.doseAndRate.0.doseQuantity.code'))->toBe('CAP')
        ->and(data_get($compoundResource, 'dispenseRequest.dispenseInterval.value'))->toBe(1)
        ->and(data_get($compoundResource, 'dispenseRequest.numberOfRepeatsAllowed'))->toBe(1)
        ->and(data_get($compoundResource, 'dispenseRequest.quantity.value'))->toEqual(21)
        ->and(data_get($compoundResource, 'dispenseRequest.quantity.code'))->toBe('CAP')
        ->and(data_get($compoundResource, 'dispenseRequest.expectedSupplyDuration.value'))->toBe(7)
        ->and($hourlyResource)->not->toBeNull()
        ->and(data_get($hourlyResource, 'dosageInstruction.0.timing.repeat.frequency'))->toBe(1)
        ->and(data_get($hourlyResource, 'dosageInstruction.0.timing.repeat.period'))->toBe(8)
        ->and(data_get($hourlyResource, 'dosageInstruction.0.timing.repeat.periodUnit'))->toBe('h');

    // Multi-tenant RLS isolation: Doctor in Tenant B cannot read Tenant A's prescription FHIR JSON
    $this->actingAs($doctorB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('dokter.pharmacy.prescriptions.fhir', $rx))
        ->assertNotFound();
});
