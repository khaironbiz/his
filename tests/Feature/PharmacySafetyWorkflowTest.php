<?php

declare(strict_types=1);

use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\PrescriptionClarification;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Event;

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

    [$encounter, $patient, $pcm] = TenantContext::run($tenant->id, function (): array {
        $patient = Patient::query()->create(['mrn' => 'RM-7001', 'full_name' => 'Andi Wijaya', 'gender' => 'male']);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-7001', 'class' => 'RJ']);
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

        return [$encounter, $patient, $pcm];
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
                    'instructions' => 'Sesudah makan',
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
        ->and($rx->items->first()->instructions)->toBe('Sesudah makan')
        ->and((float) $rx->items->first()->qty)->toBe(10.0);

    // 3. Encounter workspace displays the prescription with status SEND, FHIR JSON button, and + Buat Resep modal button
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.show', $encounter))
        ->assertOk()
        ->assertSee('+ Buat Resep')
        ->assertSee($rx->prescription_number)
        ->assertSee('SEND')
        ->assertSee('FHIR JSON')
        ->assertSee('Paracetamol 500mg Tablet')
        ->assertSee('500 mg')
        ->assertSee('Sesudah makan');

    // 4. Verify HL7 FHIR R4 MedicationRequest Bundle JSON endpoint (status send -> active, KFA, SNOMED route, timing, doseQuantity)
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
        ->assertJsonPath('entry.0.resource.status', 'active')
        ->assertJsonPath('entry.0.resource.intent', 'order')
        ->assertJsonPath('entry.0.resource.groupIdentifier.value', $rx->prescription_number)
        ->assertJsonPath('entry.0.resource.medicationCodeableConcept.coding.0.code', '93001234')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.patientInstruction', 'Sesudah makan')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.timing.repeat.frequency', 3)
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.route.coding.0.code', '26643006')
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.doseAndRate.0.doseQuantity.value', 500)
        ->assertJsonPath('entry.0.resource.dosageInstruction.0.doseAndRate.0.doseQuantity.unit', 'mg')
        ->assertJsonPath('entry.0.resource.dispenseRequest.quantity.system', 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm')
        ->assertJsonPath('entry.0.resource.dispenseRequest.quantity.code', 'TAB')
        ->assertJsonPath('entry.0.resource.dispenseRequest.quantity.unit', 'Tablet')
        ->assertJsonPath('entry.0.resource.dispenseRequest.performer.reference', 'Organization/RS-RX-UI')
        ->assertJsonPath('entry.0.resource.dispenseRequest.expectedSupplyDuration.value', 5);
});
