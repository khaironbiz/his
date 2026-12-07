<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Pharmacy\Domain\Enums\FhirMedicationRoute;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Services\MedicationCatalogService;
use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Modules\Procurement\Services\PharmacyWarehouseService;
use App\Shared\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

it('stores BPOM drug_class, Fornas/Formularium RS, default SNOMED route, and multi-barcodes with catalog sync', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-PHARM-H1', 'name' => 'RS Hardening 1', 'subdomain' => 'pharm-h1', 'is_active' => true]);

    TenantContext::run($tenant->id, function (): void {
        /** @var PharmacyWarehouseService $warehouseService */
        $warehouseService = app(PharmacyWarehouseService::class);

        $item = $warehouseService->createSupplyItem([
            'sku' => 'OBT-CODEINE-10',
            'name' => 'Codeine 10 mg Tablet',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'kfa_code' => '93008811',
            'kfa_type' => 'poa',
            'kfa_pov_code' => '92008811',
            'dosage_form' => 'TAB',
            'kfa_dosage_form_code' => 'BS066',
            'kfa_dosage_form_name' => 'Tablet',
            'nie_bpom' => 'GNL8912345610A1',
            'drug_class' => DrugClass::NARKOTIKA->value,
            'is_fornas' => true,
            'is_formularium_rs' => true,
            'default_route_snomed' => FhirMedicationRoute::ORAL->snomedCode(),
            'base_uom' => 'TAB',
            'min_stock' => 20,
            'reorder_point' => 50,
            'avg_cost' => 1500,
            'ingredients' => [[
                'kfa_substance_code' => '91000999',
                'substance_code' => 'CODEINE',
                'substance_name' => 'Codeine Phosphate',
                'strength_numerator_value' => 10,
                'strength_numerator_uom' => 'mg',
                'strength_denominator_value' => 1,
                'strength_denominator_uom' => 'TAB',
            ]],
            'barcodes' => [
                [
                    'barcode_value' => '8991234567890',
                    'barcode_type' => BarcodeType::EAN13->value,
                    'pack_uom' => 'STRIP',
                    'conversion_factor' => 10,
                ],
                [
                    'barcode_value' => '08991234567890',
                    'barcode_type' => BarcodeType::GS1_GTIN->value,
                    'pack_uom' => 'BOX',
                    'conversion_factor' => 100,
                ],
            ],
        ]);

        expect($item->barcodes)->toHaveCount(2)
            ->and($item->barcodes[0]->barcode_type)->toBe(BarcodeType::EAN13)
            ->and($item->barcodes[0]->conversion_factor)->toBe(10.0)
            ->and($item->barcodes[1]->barcode_type)->toBe(BarcodeType::GS1_GTIN)
            ->and($item->barcodes[1]->conversion_factor)->toBe(100.0);

        $med = Medication::query()->where('inventory_item_id', $item->id)->firstOrFail();

        expect($med->drug_class)->toBe(DrugClass::NARKOTIKA)
            ->and($med->is_narcotic)->toBeTrue()
            ->and($med->is_fornas)->toBeTrue()
            ->and($med->is_formularium_rs)->toBeTrue()
            ->and($med->default_route_snomed)->toBe('26643006');

        /** @var MedicationCatalogService $catalog */
        $catalog = app(MedicationCatalogService::class);
        $entry = $catalog->getByInventoryItemIds([(string) $item->id])[(string) $item->id] ?? null;

        expect($entry)->not->toBeNull()
            ->and($entry['drug_class'])->toBe('NARKOTIKA')
            ->and($entry['is_fornas'])->toBeTrue()
            ->and($entry['is_formularium_rs'])->toBeTrue()
            ->and($entry['default_route_snomed'])->toBe('26643006');
    });
});

it('derives drug_class automatically from legacy is_narcotic and is_psychotropic flags when omitted', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-PHARM-H2', 'name' => 'RS Hardening 2', 'subdomain' => 'pharm-h2', 'is_active' => true]);

    TenantContext::run($tenant->id, function (): void {
        /** @var PharmacyWarehouseService $warehouseService */
        $warehouseService = app(PharmacyWarehouseService::class);

        $item = $warehouseService->createSupplyItem([
            'sku' => 'OBT-DIAZEPAM-5',
            'name' => 'Diazepam 5 mg Tablet',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'is_psychotropic' => true,
            'base_uom' => 'TAB',
            'ingredients' => [[
                'substance_name' => 'Diazepam',
                'strength_numerator_value' => 5,
                'strength_numerator_uom' => 'mg',
            ]],
        ]);

        $med = Medication::query()->where('inventory_item_id', $item->id)->firstOrFail();

        expect($med->drug_class)->toBe(DrugClass::PSIKOTROPIKA)
            ->and($med->is_psychotropic)->toBeTrue()
            ->and($med->is_fornas)->toBeFalse()
            ->and($med->is_formularium_rs)->toBeTrue();
    });
});

it('enforces multi-tenant isolation and per-tenant uniqueness for inventory_item_barcodes', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-BC-A', 'name' => 'RS Barcode A', 'subdomain' => 'bc-a', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-BC-B', 'name' => 'RS Barcode B', 'subdomain' => 'bc-b', 'is_active' => true]);

    $sharedGtin = '08990000112233';

    $barcodeAId = TenantContext::run($tenantA->id, function () use ($sharedGtin): string {
        $itemA = InventoryItem::query()->create([
            'sku' => 'ALK-SPUIT-3CC',
            'name' => 'Spuit 3cc',
            'supply_type' => PharmacySupplyType::ALKES_HABIS_PAKAI->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'PCS',
        ]);

        $bcA = InventoryItemBarcode::query()->create([
            'inventory_item_id' => $itemA->id,
            'barcode_value' => $sharedGtin,
            'barcode_type' => BarcodeType::GS1_GTIN,
            'pack_uom' => 'BOX',
            'conversion_factor' => 100,
        ]);

        // Duplicate barcode within Tenant A must fail unique constraint
        expect(fn () => InventoryItemBarcode::query()->create([
            'inventory_item_id' => $itemA->id,
            'barcode_value' => $sharedGtin,
            'barcode_type' => BarcodeType::EAN13,
            'pack_uom' => 'PCS',
            'conversion_factor' => 1,
        ]))->toThrow(UniqueConstraintViolationException::class);

        return (string) $bcA->id;
    });

    // Tenant B cannot see Tenant A's barcode AND can register the same GTIN for its own catalog
    TenantContext::run($tenantB->id, function () use ($barcodeAId, $sharedGtin): void {
        expect(InventoryItemBarcode::query()->find($barcodeAId))->toBeNull();

        $itemB = InventoryItem::query()->create([
            'sku' => 'ALK-SPUIT-3CC',
            'name' => 'Spuit 3cc Tenant B',
            'supply_type' => PharmacySupplyType::ALKES_HABIS_PAKAI->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'PCS',
        ]);

        $bcB = InventoryItemBarcode::query()->create([
            'inventory_item_id' => $itemB->id,
            'barcode_value' => $sharedGtin,
            'barcode_type' => BarcodeType::GS1_GTIN,
            'pack_uom' => 'BOX',
            'conversion_factor' => 100,
        ]);

        expect($bcB->barcode_value)->toBe($sharedGtin)
            ->and(InventoryItemBarcode::query()->count())->toBe(1);
    });
});

it('rolls back inventory item and medication atomically when barcode conversion_factor is invalid', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-PHARM-ACID', 'name' => 'RS ACID Barcode', 'subdomain' => 'pharm-acid', 'is_active' => true]);

    TenantContext::run($tenant->id, function (): void {
        /** @var PharmacyWarehouseService $warehouseService */
        $warehouseService = app(PharmacyWarehouseService::class);

        expect(fn () => $warehouseService->createSupplyItem([
            'sku' => 'OBT-ROLLBACK-01',
            'name' => 'Paracetamol Rollback 500mg',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'drug_class' => DrugClass::BEBAS->value,
            'base_uom' => 'TAB',
            'ingredients' => [[
                'substance_name' => 'Paracetamol',
                'strength_numerator_value' => 500,
                'strength_numerator_uom' => 'mg',
            ]],
            'barcodes' => [[
                'barcode_value' => '8999999999999',
                'barcode_type' => BarcodeType::EAN13->value,
                'pack_uom' => 'BOX',
                'conversion_factor' => 0,
            ]],
        ]))->toThrow(ValidationException::class);

        expect(InventoryItem::query()->where('sku', 'OBT-ROLLBACK-01')->exists())->toBeFalse()
            ->and(Medication::query()->where('name', 'Paracetamol Rollback 500mg')->exists())->toBeFalse()
            ->and(InventoryItemBarcode::query()->where('barcode_value', '8999999999999')->exists())->toBeFalse();
    });
});
