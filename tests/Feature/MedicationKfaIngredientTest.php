<?php

declare(strict_types=1);

use App\Modules\Clinical\Models\AllergyIntolerance;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Domain\Enums\KfaProductType;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationIngredient;
use App\Modules\Pharmacy\Services\FhirMedicationRequestPayloadBuilder;
use App\Modules\Pharmacy\Services\PrescriptionService;
use App\Shared\Support\TenantContext;
use Illuminate\Validation\ValidationException;

it('stores multi-ingredient KFA medications, searches by ingredient/POV, enforces Allergy CDS on secondary ingredients, and emits FHIR Medication.ingredient', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-KFA', 'name' => 'RS KFA Test', 'subdomain' => 'kfa', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.kfa');

    [$patient, $encounter, $coAmoxiclav] = TenantContext::run($tenant->id, function (): array {
        $patient = Patient::query()->create(['mrn' => 'RM-KFA-01', 'full_name' => 'Budi Santoso', 'gender' => 'male']);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-KFA-01', 'class' => 'RJ']);

        AllergyIntolerance::query()->create([
            'patient_id' => $patient->id,
            'category' => 'medication',
            'substance_code' => 'CLAVULANATE',
            'substance_name' => 'Asam Klavulanat',
            'criticality' => 'high',
            'clinical_status' => 'active',
        ]);

        $coAmoxiclav = Medication::query()->create([
            'name' => 'Claneksi 625mg Kaplet',
            'substance_code' => 'PENICILLIN',
            'kfa_code' => '93001234',
            'kfa_type' => KfaProductType::POA,
            'kfa_pov_code' => '92000512',
            'kfa_display' => 'Amoxicillin 500 mg / Asam Klavulanat 125 mg Kaplet Salut Selaput',
            'dosage_form' => 'TAB',
            'kfa_dosage_form_code' => 'BS066',
            'kfa_dosage_form_name' => 'Tablet',
            'nie_bpom' => 'DKL9922229109A1',
            'manufacturer_name' => 'PT Sanbe Farma',
            'is_generic' => false,
            'is_active' => true,
        ]);

        MedicationIngredient::query()->create([
            'medication_id' => $coAmoxiclav->id,
            'kfa_substance_code' => '91000018',
            'substance_code' => 'PENICILLIN',
            'substance_name' => 'Amoxicillin Trihydrate',
            'is_active' => true,
            'strength_numerator_value' => 500,
            'strength_numerator_uom' => 'mg',
            'strength_denominator_value' => 1,
            'strength_denominator_uom' => 'TAB',
            'sort_order' => 1,
        ]);

        MedicationIngredient::query()->create([
            'medication_id' => $coAmoxiclav->id,
            'kfa_substance_code' => '91000142',
            'substance_code' => 'CLAVULANATE',
            'substance_name' => 'Asam Klavulanat',
            'is_active' => true,
            'strength_numerator_value' => 125,
            'strength_numerator_uom' => 'mg',
            'strength_denominator_value' => 1,
            'strength_denominator_uom' => 'TAB',
            'sort_order' => 2,
        ]);

        return [$patient, $encounter, $coAmoxiclav];
    });

    TenantContext::run($tenant->id, function () use ($coAmoxiclav, $patient, $encounter, $doctor): void {
        $med = Medication::query()->with('activeIngredients')->findOrFail($coAmoxiclav->id);
        expect($med->kfa_type)->toBe(KfaProductType::POA)
            ->and($med->activeIngredients)->toHaveCount(2)
            ->and($med->activeIngredients[0]->formattedStrength())->toBe('500 mg / TAB')
            ->and($med->activeIngredients[1]->formattedStrength())->toBe('125 mg / TAB')
            ->and($med->allSubstanceCodes())->toBe(['PENICILLIN', 'CLAVULANATE']);

        /** @var PrescriptionService $service */
        $service = app(PrescriptionService::class);

        // Search by secondary ingredient name & KFA POV code
        expect($service->searchMedications('Klavulanat')->pluck('id')->all())->toContain($coAmoxiclav->id);
        expect($service->searchMedications('92000512')->pluck('id')->all())->toContain($coAmoxiclav->id);
        expect($service->searchMedications('91000142')->pluck('id')->all())->toContain($coAmoxiclav->id);

        // Allergy CDS blocks prescription based on secondary active ingredient (CLAVULANATE)
        expect(fn () => $service->createPrescription(
            encounterId: $encounter->id,
            patientId: $patient->id,
            prescriberId: $doctor->id,
            items: [[
                'medication_id' => $coAmoxiclav->id,
                'qty' => 10,
                'dosage_form' => 'TAB',
                'dose' => '1 tab',
                'frequency' => '3x1',
            ]],
        ))->toThrow(ValidationException::class, 'Asam Klavulanat');

        // With override, prescription succeeds and FHIR contained Medication lists both KFA BZA ingredients
        $request = $service->createPrescription(
            encounterId: $encounter->id,
            patientId: $patient->id,
            prescriberId: $doctor->id,
            items: [[
                'medication_id' => $coAmoxiclav->id,
                'qty' => 10,
                'dosage_form' => 'TAB',
                'dose' => '1 tab',
                'frequency' => '3x1',
            ]],
            overrideAllergy: true,
        );

        /** @var FhirMedicationRequestPayloadBuilder $builder */
        $builder = app(FhirMedicationRequestPayloadBuilder::class);
        $bundle = $builder->buildBundle($request->load('encounter.patient', 'prescriber', 'items.medication.activeIngredients'));

        $containedMed = $bundle['entry'][0]['resource']['contained'][0];
        expect($containedMed['resourceType'])->toBe('Medication')
            ->and($containedMed['form']['coding'][0]['code'])->toBe('BS066')
            ->and($containedMed['ingredient'])->toHaveCount(2)
            ->and($containedMed['ingredient'][0]['itemCodeableConcept']['coding'][0]['code'])->toBe('91000018')
            ->and($containedMed['ingredient'][0]['strength']['numerator']['value'])->toBe(500.0)
            ->and($containedMed['ingredient'][1]['itemCodeableConcept']['coding'][0]['code'])->toBe('91000142')
            ->and($containedMed['ingredient'][1]['strength']['numerator']['value'])->toBe(125.0);
    });
});

it('isolates pharmacy.medication_ingredients strictly per tenant', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-KFA-A', 'name' => 'RS KFA A', 'subdomain' => 'kfaa', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-KFA-B', 'name' => 'RS KFA B', 'subdomain' => 'kfab', 'is_active' => true]);

    TenantContext::run($tenantA->id, function (): void {
        $med = Medication::query()->create(['name' => 'Paracetamol 500mg', 'kfa_code' => '92000283']);
        MedicationIngredient::query()->create([
            'medication_id' => $med->id,
            'kfa_substance_code' => '91000049',
            'substance_code' => 'PARACETAMOL',
            'substance_name' => 'Paracetamol',
            'strength_numerator_value' => 500,
            'strength_numerator_uom' => 'mg',
            'strength_denominator_value' => 1,
            'strength_denominator_uom' => 'TAB',
        ]);
    });

    TenantContext::run($tenantB->id, function (): void {
        expect(MedicationIngredient::query()->count())->toBe(0);
    });

    TenantContext::run($tenantA->id, function (): void {
        expect(MedicationIngredient::query()->count())->toBe(1);
    });
});
