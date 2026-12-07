<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Enums\StorageCondition;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Modules\Procurement\Models\ItemCategory;
use App\Modules\Procurement\Models\ItemUom;
use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\TenantContext;

it('manages categories and auto-generates sequential <PREFIX>-00001 SKUs across Farmasi, Umum, and Gizi', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-SKU-1', 'name' => 'RS Master SKU', 'subdomain' => 'sku1', 'is_active' => true]);

    $gfUser = setupClinicalActor($tenant, 'gudang_farmasi', 'gf.sku');
    $guUser = setupClinicalActor($tenant, 'gudang_umum', 'gu.sku');
    $ggUser = setupClinicalActor($tenant, 'gudang_gizi', 'gg.sku');

    // 1. Gudang Umum: create category with prefix ATK -> auto-generate ATK-00001 & ATK-00002
    $this->actingAs($guUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_umum.procurement.categories.store'), [
            'code' => 'KAT-ATK',
            'name' => 'Alat Tulis Kantor',
            'sku_prefix' => 'ATK',
        ])
        ->assertRedirect();

    $catAtk = TenantContext::run($tenant->id, static fn () => ItemCategory::query()->where('code', 'KAT-ATK')->firstOrFail());
    expect($catAtk->warehouse_scope)->toBe('general');

    $this->actingAs($guUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_umum.procurement.skus.store'), [
            'name' => 'Kertas HVS A4 80gsm',
            'item_category_id' => $catAtk->id,
            'base_uom' => 'RIM',
            'min_stock' => 10,
            'reorder_point' => 25,
        ])
        ->assertRedirect();

    $this->actingAs($guUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_umum.procurement.skus.store'), [
            'name' => 'Pulpen Hitam Standard',
            'item_category_id' => $catAtk->id,
            'base_uom' => 'PCS',
        ])
        ->assertRedirect();

    // 2. Gudang Gizi: create category with prefix GZB -> auto-generate GZB-00001
    $this->actingAs($ggUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_gizi.procurement.categories.store'), [
            'code' => 'KAT-GZB',
            'name' => 'Bahan Makanan Basah',
            'sku_prefix' => 'GZB',
        ])
        ->assertRedirect();

    $catGzb = TenantContext::run($tenant->id, static fn () => ItemCategory::query()->where('code', 'KAT-GZB')->firstOrFail());

    $this->actingAs($ggUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_gizi.procurement.skus.store'), [
            'name' => 'Daging Ayam Fillet Segar',
            'item_category_id' => $catGzb->id,
            'base_uom' => 'GRAM',
            'storage_condition' => StorageCondition::COLD_2_8->value,
        ])
        ->assertRedirect();

    // 3. Gudang Farmasi: create Obat SKU -> auto-generate OBT-00001 & sync to pharmacy.medications
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.skus.store'), [
            'name' => 'Paracetamol 500mg Tablet',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'base_uom' => 'TAB',
            'kfa_code' => '93000111',
            'ingredients' => [
                ['substance_name' => 'Paracetamol', 'strength_numerator_value' => 500, 'strength_numerator_uom' => 'mg'],
            ],
        ])
        ->assertRedirect();

    TenantContext::run($tenant->id, static function (): void {
        expect(InventoryItem::query()->where('sku', 'ATK-00001')->exists())->toBeTrue()
            ->and(InventoryItem::query()->where('sku', 'ATK-00002')->exists())->toBeTrue()
            ->and(InventoryItem::query()->where('sku', 'GZB-00001')->where('warehouse_scope', 'nutrition')->exists())->toBeTrue()
            ->and(InventoryItem::query()->where('sku', 'OBT-00001')->where('warehouse_scope', 'pharmacy')->exists())->toBeTrue();

        $med = Medication::query()->where('kfa_code', '93000111')->first();
        expect($med)->not->toBeNull()
            ->and($med->name)->toBe('Paracetamol 500mg Tablet');
    });
});

it('locks SKU code and base_uom once item has transaction history, syncs pharmacy edits, and manages Multi-UOM and Multi-Barcode', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-SKU-2', 'name' => 'RS Lock & UOM', 'subdomain' => 'sku2', 'is_active' => true]);
    $gfUser = setupClinicalActor($tenant, 'gudang_farmasi', 'gf.lock');

    // Create Pharmacy Obat SKU
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.skus.store'), [
            'sku' => 'OBT-INIT',
            'name' => 'Amoxicillin 500mg',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'base_uom' => 'CAP',
            'ingredients' => [
                ['substance_name' => 'Amoxicillin', 'strength_numerator_value' => 500, 'strength_numerator_uom' => 'mg'],
            ],
        ])
        ->assertRedirect();

    $item = TenantContext::run($tenant->id, static fn () => InventoryItem::query()->where('sku', 'OBT-INIT')->firstOrFail());

    // 1. Before any transaction: SKU & base_uom CAN be updated, and pharmacy.medications syncs via PharmacySupplyItemUpdated
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('gudang_farmasi.procurement.skus.update', $item), [
            'sku' => 'OBT-AMOX500',
            'name' => 'Amoxicillin 500mg Kaplet',
            'base_uom' => 'TAB',
            'min_stock' => 50,
            'reorder_point' => 150,
        ])
        ->assertRedirect();

    TenantContext::run($tenant->id, static function () use ($item): void {
        $fresh = $item->fresh();
        expect($fresh->sku)->toBe('OBT-AMOX500')
            ->and($fresh->base_uom)->toBe('TAB')
            ->and($fresh->name)->toBe('Amoxicillin 500mg Kaplet');

        $med = Medication::query()->where('inventory_item_id', $item->id)->firstOrFail();
        expect($med->name)->toBe('Amoxicillin 500mg Kaplet');
    });

    // 2. Add Multi-UOM (1 BOX = 100 TAB, 1 STRIP = 10 TAB) & reject UOM equal to base_uom
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.skus.uoms.store', $item), [
            'uom_name' => 'TAB',
            'conversion_factor' => 1,
        ])
        ->assertSessionHasErrors('uom_name');

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.skus.uoms.store', $item), [
            'uom_name' => 'BOX',
            'conversion_factor' => 100,
            'is_purchase_uom' => true,
        ])
        ->assertRedirect();

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.skus.uoms.store', $item), [
            'uom_name' => 'STRIP',
            'conversion_factor' => 10,
            'is_dispense_uom' => true,
        ])
        ->assertRedirect();

    // 3. Add Multi-Barcode & test lookup endpoint
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.skus.barcodes.store', $item), [
            'barcode_value' => '8991000200300',
            'barcode_type' => BarcodeType::EAN13->value,
            'pack_uom' => 'BOX',
            'conversion_factor' => 100,
        ])
        ->assertRedirect();

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->getJson(route('gudang_farmasi.procurement.skus.lookup_barcode', ['code' => '8991000200300']))
        ->assertOk()
        ->assertJsonPath('data.sku', 'OBT-AMOX500')
        ->assertJsonPath('data.pack_uom', 'BOX')
        ->assertJsonPath('data.conversion_factor', 100);

    // 4. Create StockBatch (transaction history) -> now SKU & base_uom MUST be locked
    TenantContext::run($tenant->id, static function () use ($item): void {
        $wh = Warehouse::query()->create(['code' => 'GD-FARMASI', 'name' => 'Gudang Farmasi', 'type' => 'pharmacy_warehouse', 'is_active' => true]);
        StockBatch::query()->create([
            'warehouse_id' => $wh->id,
            'inventory_item_id' => $item->id,
            'batch_number' => 'B-001',
            'qty_on_hand' => 100,
            'unit_cost' => 500,
        ]);

        expect(ItemUom::query()->where('inventory_item_id', $item->id)->count())->toBe(2)
            ->and(InventoryItemBarcode::query()->where('inventory_item_id', $item->id)->count())->toBe(1);
    });

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('gudang_farmasi.procurement.skus.update', $item), [
            'sku' => 'OBT-CHANGED',
            'name' => 'Amoxicillin 500mg Kaplet',
            'base_uom' => 'TAB',
        ])
        ->assertSessionHasErrors('sku');

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('gudang_farmasi.procurement.skus.update', $item), [
            'sku' => 'OBT-AMOX500',
            'name' => 'Amoxicillin 500mg Kaplet',
            'base_uom' => 'CAP',
        ])
        ->assertSessionHasErrors('base_uom');

    // Toggle status still works
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('gudang_farmasi.procurement.skus.toggle', $item))
        ->assertRedirect();

    expect(TenantContext::run($tenant->id, static fn () => $item->fresh()->is_active))->toBeFalse();
});

it('enforces strict warehouse_scope isolation and multi-tenant isolation for Master SKU', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-ISO-A', 'name' => 'RS Iso A', 'subdomain' => 'isoa', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-ISO-B', 'name' => 'RS Iso B', 'subdomain' => 'isob', 'is_active' => true]);

    $gfA = setupClinicalActor($tenantA, 'gudang_farmasi', 'gf.isoa');
    $guA = setupClinicalActor($tenantA, 'gudang_umum', 'gu.isoa');
    $gfB = setupClinicalActor($tenantB, 'gudang_farmasi', 'gf.isob');

    $pharmaItemA = TenantContext::run($tenantA->id, static fn () => InventoryItem::query()->create([
        'sku' => 'ALK-00001',
        'name' => 'Sarung Tangan Steril',
        'supply_type' => PharmacySupplyType::ALKES_HABIS_PAKAI->value,
        'warehouse_scope' => 'pharmacy',
        'base_uom' => 'PSG',
        'is_active' => true,
    ]));

    // Gudang Umum in same tenant cannot view pharmacy SKU via its own SKU route (404) or access Gudang Farmasi routes (403)
    $this->actingAs($guA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('gudang_umum.procurement.skus.show', $pharmaItemA))
        ->assertNotFound();

    $this->actingAs($guA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('gudang_farmasi.procurement.skus.index'))
        ->assertForbidden();

    // Tenant B Gudang Farmasi cannot view Tenant A's SKU (404)
    $this->actingAs($gfB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('gudang_farmasi.procurement.skus.show', $pharmaItemA))
        ->assertNotFound();

    // Tenant A Gudang Farmasi CAN view its own SKU (200)
    $this->actingAs($gfA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('gudang_farmasi.procurement.skus.show', $pharmaItemA))
        ->assertOk()
        ->assertSee('Sarung Tangan Steril');
});
