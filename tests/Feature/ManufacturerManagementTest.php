<?php

declare(strict_types=1);

use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Services\FhirMedicationRequestPayloadBuilder;
use App\Modules\Pharmacy\Services\PrescriptionService;
use App\Modules\Procurement\Domain\Enums\ManufacturerType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\Manufacturer;
use App\Shared\Support\TenantContext;

it('manages manufacturers exclusively for Gudang Farmasi/Admin with min-3-char API search, FHIR Medication.manufacturer, and tenant isolation', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-MFR-A', 'name' => 'RS MFR A', 'subdomain' => 'mfra', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-MFR-B', 'name' => 'RS MFR B', 'subdomain' => 'mfrb', 'is_active' => true]);

    $gfUserA = setupClinicalActor($tenantA, 'gudang_farmasi', 'gf.mfr.a');
    $apotekerA = setupClinicalActor($tenantA, 'apoteker', 'apt.mfr.a');
    $guUserA = setupClinicalActor($tenantA, 'gudang_umum', 'gu.mfr.a');
    $doctorA = setupClinicalActor($tenantA, 'dokter', 'dr.mfr.a');

    // RBAC: non-gudang_farmasi/admin roles get 403
    $this->actingAs($apotekerA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('gudang_farmasi.procurement.manufacturers.index'))
        ->assertForbidden();

    $this->actingAs($guUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('gudang_farmasi.procurement.manufacturers.index'))
        ->assertForbidden();

    // Create manufacturer with SATUSEHAT Org ID
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('gudang_farmasi.procurement.manufacturers.store'), [
            'code' => 'MFR-SANBE',
            'name' => 'PT Sanbe Farma',
            'type' => ManufacturerType::PHARMA->value,
            'satusehat_org_id' => '100028451',
            'country_code' => 'ID',
            'country' => 'Indonesia',
            'bpom_code' => 'IF-001234',
        ])
        ->assertRedirect(route('gudang_farmasi.procurement.manufacturers.index'));

    // Duplicate code within same tenant is rejected
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('gudang_farmasi.procurement.manufacturers.store'), [
            'code' => 'MFR-SANBE',
            'name' => 'Duplicate Sanbe',
            'type' => ManufacturerType::PHARMA->value,
        ])
        ->assertSessionHasErrors('code');

    // API search requires min 3 chars
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->getJson(route('gudang_farmasi.procurement.manufacturers.search', ['q' => 'Sa']))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.min_length', 3);

    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->getJson(route('gudang_farmasi.procurement.manufacturers.search', ['q' => 'San']))
        ->assertOk()
        ->assertJsonPath('data.0.code', 'MFR-SANBE')
        ->assertJsonPath('data.0.satusehat_org_id', '100028451');

    $mfr = TenantContext::run($tenantA->id, fn () => Manufacturer::query()->where('code', 'MFR-SANBE')->firstOrFail());

    // Multi-tenant isolation: Tenant B cannot see Tenant A's manufacturer
    TenantContext::run($tenantB->id, function (): void {
        expect(Manufacturer::query()->count())->toBe(0);
    });

    // Register Obat linked to Manufacturer -> propagates to Medication & FHIR Medication.manufacturer
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('gudang_farmasi.procurement.items.store'), [
            'sku' => 'OBT-SANMOL500',
            'name' => 'Sanmol 500mg Tablet',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'manufacturer_id' => $mfr->id,
            'kfa_code' => '93000111',
            'kfa_type' => 'poa',
            'dosage_form' => 'TAB',
            'kfa_dosage_form_code' => 'BS066',
            'base_uom' => 'TAB',
            'ingredients' => [[
                'kfa_substance_code' => '91000049',
                'substance_code' => 'PARACETAMOL',
                'substance_name' => 'Paracetamol',
                'strength_numerator_value' => 500,
                'strength_numerator_uom' => 'mg',
                'strength_denominator_value' => 1,
                'strength_denominator_uom' => 'TAB',
            ]],
        ])
        ->assertRedirect();

    TenantContext::run($tenantA->id, function () use ($mfr, $doctorA): void {
        $item = InventoryItem::query()->where('sku', 'OBT-SANMOL500')->firstOrFail();
        $med = Medication::query()->where('inventory_item_id', $item->id)->firstOrFail();

        expect($item->manufacturer_id)->toBe($mfr->id)
            ->and($med->manufacturer_id)->toBe($mfr->id)
            ->and($med->manufacturer_name)->toBe('PT Sanbe Farma');

        $patient = Patient::query()->create(['mrn' => 'RM-MFR-01', 'full_name' => 'Pasien MFR', 'gender' => 'male']);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-MFR-01', 'class' => 'RJ']);

        /** @var PrescriptionService $rxService */
        $rxService = app(PrescriptionService::class);
        $rx = $rxService->createPrescription(
            encounterId: $encounter->id,
            patientId: $patient->id,
            prescriberId: $doctorA->id,
            items: [[
                'medication_id' => $med->id,
                'qty' => 10,
                'dosage_form' => 'TAB',
                'dose' => '1 tab',
                'frequency' => '3x1',
            ]],
        );

        /** @var FhirMedicationRequestPayloadBuilder $builder */
        $builder = app(FhirMedicationRequestPayloadBuilder::class);
        $bundle = $builder->buildBundle($rx->load('encounter.patient', 'prescriber', 'items.medication.activeIngredients'));
        $containedMed = $bundle['entry'][0]['resource']['contained'][0];

        expect($containedMed['manufacturer']['reference'])->toBe('Organization/100028451')
            ->and($containedMed['manufacturer']['display'])->toBe('PT Sanbe Farma');
    });

    // Toggle manufacturer inactive -> excluded from search API
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->patch(route('gudang_farmasi.procurement.manufacturers.toggle', $mfr))
        ->assertRedirect(route('gudang_farmasi.procurement.manufacturers.index'));

    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->getJson(route('gudang_farmasi.procurement.manufacturers.search', ['q' => 'San']))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
