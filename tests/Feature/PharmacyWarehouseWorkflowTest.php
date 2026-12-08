<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\StockMovement;
use App\Modules\Procurement\Models\StockOpname;
use App\Modules\Procurement\Models\StockOpnameItem;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\RoleNavigationBuilder;
use App\Shared\Support\TenantContext;
use Database\Seeders\CodeSystemSeeder;
use Database\Seeders\IamSeeder;

it('seeds Gudang Farmasi, Gudang Umum, and Gudang Gizi roles and enforces strict role-based access and sidebar menus', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-DEMO', 'name' => 'RS Demo', 'subdomain' => 'demo', 'is_active' => true]);

    (new IamSeeder)->run();

    $gfUser = setupClinicalActor($tenant, 'gudang_farmasi', 'staf.gf');
    $guUser = setupClinicalActor($tenant, 'gudang_umum', 'staf.gu');
    $ggUser = setupClinicalActor($tenant, 'gudang_gizi', 'staf.gg');

    // Gudang Farmasi can access its own routes, but forbidden on Gudang Umum & Gudang Gizi
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_farmasi.procurement.stock.index'))
        ->assertOk()
        ->assertSee('Gudang Farmasi');

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_umum.procurement.dashboard'))
        ->assertForbidden();

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_gizi.procurement.dashboard'))
        ->assertForbidden();

    // Gudang Umum can access its own dashboard, but forbidden on Gudang Farmasi
    $this->actingAs($guUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_umum.procurement.dashboard'))
        ->assertOk()
        ->assertSee('Workspace Gudang Umum');

    $this->actingAs($guUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_farmasi.procurement.stock.index'))
        ->assertForbidden();

    // Gudang Gizi can access its own dashboard, but forbidden on Gudang Farmasi
    $this->actingAs($ggUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_gizi.procurement.dashboard'))
        ->assertOk()
        ->assertSee('Workspace Gudang Gizi');

    $this->actingAs($ggUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_farmasi.procurement.stock.index'))
        ->assertForbidden();

    // Sidebar navigation check per role
    TenantContext::run($tenant->id, function () use ($gfUser, $guUser, $ggUser): void {
        $gfGroups = array_column(RoleNavigationBuilder::forUser($gfUser), 'group');
        $guGroups = array_column(RoleNavigationBuilder::forUser($guUser), 'group');
        $ggGroups = array_column(RoleNavigationBuilder::forUser($ggUser), 'group');

        expect($gfGroups)->toContain('Stok & Transaksi', 'Master Logistik')->not->toContain('Gudang Umum')->not->toContain('Gudang Gizi')
            ->and($guGroups)->toContain('Gudang Umum')->not->toContain('Stok & Transaksi')->not->toContain('Master Logistik')
            ->and($ggGroups)->toContain('Gudang Gizi')->not->toContain('Stok & Transaksi')->not->toContain('Master Logistik');
    });
});

it('executes full Gudang Farmasi flow: Obat/Alkes/BMHP catalog, PO, GRN batch stock, Stock Opname, Berita Acara, and stock adjustment', function (): void {
    (new CodeSystemSeeder)->run();
    $bzaAmox = TerminologyConcept::query()->where('code', '91000018')->where('parent_code', KfaSubstanceService::PARENT_CODE_BZA)->firstOrFail();
    $bzaClav = TerminologyConcept::query()->where('code', '91000142')->where('parent_code', KfaSubstanceService::PARENT_CODE_BZA)->firstOrFail();

    $tenant = Tenant::query()->create(['code' => 'RS-GF', 'name' => 'RS Gudang Farmasi', 'subdomain' => 'gf', 'is_active' => true]);
    $gfUser = setupClinicalActor($tenant, 'gudang_farmasi', 'hendra.gf');

    // 1a. Obat without KFA ingredients must fail validation
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.items.store'), [
            'sku' => 'OBT-INVALID',
            'name' => 'Obat Tanpa Komposisi',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'base_uom' => 'TAB',
        ])
        ->assertSessionHasErrors('ingredients');

    // 1b. Register Obat (with KFA multi-ingredient composition), Alkes Habis Pakai, and BMHP + Vendor
    foreach ([
        [
            'sku' => 'OBT-COAMOX625',
            'name' => 'Co-Amoxiclav 625mg Kaplet',
            'supply_type' => PharmacySupplyType::OBAT->value,
            'kfa_code' => '93001234',
            'kfa_type' => 'poa',
            'kfa_pov_code' => '92000512',
            'dosage_form' => 'TAB',
            'kfa_dosage_form_code' => 'BS066',
            'nie_bpom' => 'DKL9922229109A1',
            'manufacturer_name' => 'PT Sanbe Farma',
            'is_generic' => false,
            'is_lasa' => true,
            'base_uom' => 'TAB',
            'ingredients' => [
                [
                    'bza_concept_id' => $bzaAmox->id,
                    'kfa_substance_code' => '91000018',
                    'substance_code' => 'PENICILLIN',
                    'substance_name' => 'Amoxicillin Trihydrate',
                    'strength_numerator_value' => 500,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'TAB',
                ],
                [
                    'kfa_substance_code' => '91000142',
                    'substance_code' => 'CLAVULANATE',
                    'substance_name' => 'Asam Klavulanat',
                    'strength_numerator_value' => 125,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'TAB',
                ],
            ],
        ],
        ['sku' => 'ALK-IVCATH20', 'name' => 'IV Catheter 20G Steril', 'supply_type' => PharmacySupplyType::ALKES_HABIS_PAKAI->value, 'kfa_code' => null, 'base_uom' => 'PCS'],
        ['sku' => 'BMHP-SYR3ML', 'name' => 'Spuit 3mL Disposable', 'supply_type' => PharmacySupplyType::BMHP->value, 'kfa_code' => null, 'base_uom' => 'PCS'],
    ] as $payload) {
        $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
            ->post(route('gudang_farmasi.procurement.items.store'), $payload)
            ->assertRedirect();
    }

    // Verify Pharmacy KFA catalog & ingredients were projected via event listener and rendered in stock table
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_farmasi.procurement.stock.index'))
        ->assertOk()
        ->assertSee('Co-Amoxiclav 625mg Kaplet')
        ->assertSee('Amoxicillin Trihydrate')
        ->assertSee('Asam Klavulanat')
        ->assertSee('500 mg / TAB')
        ->assertSee('125 mg / TAB')
        ->assertSee('91000018');

    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.vendors.store'), [
            'code' => 'PBF-KF01',
            'name' => 'PT Kimia Farma Trading',
            'type' => 'pbf',
        ])
        ->assertRedirect();

    [$vendor, $obat, $bmhp, $warehouse] = TenantContext::run($tenant->id, function () use ($bzaAmox, $bzaClav): array {
        $wh = Warehouse::query()->where('code', 'GD-FARMASI')->firstOrFail();

        $obat = InventoryItem::query()->where('sku', 'OBT-COAMOX625')->firstOrFail();
        $med = Medication::query()->with('activeIngredients.bzaConcept')->where('inventory_item_id', $obat->id)->firstOrFail();
        expect($med->kfa_code)->toBe('93001234')
            ->and($med->kfa_pov_code)->toBe('92000512')
            ->and($med->activeIngredients)->toHaveCount(2)
            ->and($med->activeIngredients[0]->bza_concept_id)->toBe($bzaAmox->id)
            ->and($med->activeIngredients[0]->bzaConcept?->code)->toBe('91000018')
            ->and($med->activeIngredients[1]->bza_concept_id)->toBe($bzaClav->id)
            ->and($med->activeIngredients[1]->bzaConcept?->code)->toBe('91000142');

        return [
            Vendor::query()->where('code', 'PBF-KF01')->firstOrFail(),
            $obat,
            InventoryItem::query()->where('sku', 'BMHP-SYR3ML')->firstOrFail(),
            $wh,
        ];
    });

    // 2. Create Purchase Order (PO) — exclusively by `pengadaan` role
    $pengadaanUser = setupClinicalActor($tenant, 'pengadaan', 'rizal.pengadaan');

    // Gudang Farmasi is strictly forbidden from creating PO/SP
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.orders.store'), [
            'vendor_id' => $vendor->id,
            'items' => [
                ['inventory_item_id' => $obat->id, 'qty' => 200, 'unit_price' => 500],
            ],
        ])
        ->assertForbidden();

    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.orders.store'), [
            'vendor_id' => $vendor->id,
            'items' => [
                ['inventory_item_id' => $obat->id, 'qty' => 200, 'unit_price' => 500],
                ['inventory_item_id' => $bmhp->id, 'qty' => 100, 'unit_price' => 1200],
            ],
        ])
        ->assertRedirect(route('pengadaan.procurement.orders.index'));

    $po = TenantContext::run($tenant->id, fn () => PurchaseOrder::query()->firstOrFail());
    expect($po->total_amount)->toBe(220000.0)
        ->and($po->status)->toBe('ordered');

    // 3. Receive Goods (GRN) with Batch & ED
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.receipts.store'), [
            'warehouse_id' => $warehouse->id,
            'vendor_id' => $vendor->id,
            'purchase_order_id' => $po->id,
            'vendor_invoice_number' => 'INV-KF-2026-01',
            'items' => [
                [
                    'inventory_item_id' => $obat->id,
                    'batch_number' => 'B-PCM-2601',
                    'expired_date' => now()->addYear()->toDateString(),
                    'qty_received' => 200,
                    'unit_cost' => 500,
                ],
                [
                    'inventory_item_id' => $bmhp->id,
                    'batch_number' => 'B-SYR-2601',
                    'expired_date' => now()->addMonths(18)->toDateString(),
                    'qty_received' => 100,
                    'unit_cost' => 1200,
                ],
            ],
        ])
        ->assertRedirect(route('gudang_farmasi.procurement.receipts.index'));

    [$batchObat, $batchBmhp] = TenantContext::run($tenant->id, function () use ($po, $obat, $bmhp): array {
        expect($po->fresh()->status)->toBe('received')
            ->and(GoodsReceipt::query()->count())->toBe(1)
            ->and(StockMovement::query()->where('movement_type', 'IN_GRN')->count())->toBe(2);

        return [
            StockBatch::query()->where('inventory_item_id', $obat->id)->firstOrFail(),
            StockBatch::query()->where('inventory_item_id', $bmhp->id)->firstOrFail(),
        ];
    });

    expect($batchObat->qty_on_hand)->toBe(200.0)
        ->and($batchBmhp->qty_on_hand)->toBe(100.0);

    // 4. Perform Stock Opname (with discrepancy: Obat physical 195 vs system 200) -> Generates Berita Acara
    $opnameResponse = $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.opnames.store'), [
            'warehouse_id' => $warehouse->id,
            'opname_date' => now()->toDateString(),
            'ba_title' => 'Berita Acara Stock Opname Akhir Bulan',
            'witness_1_name' => 'apt. Dewi Lestari',
            'witness_2_name' => 'Budi Santoso',
            'supervisor_name' => 'dr. Kepala Instalasi',
            'adjustment_notes' => '5 tablet rusak kemasan',
            'entries' => [
                ['stock_batch_id' => $batchObat->id, 'physical_qty' => 195, 'notes' => 'Rusak 5 tab'],
                ['stock_batch_id' => $batchBmhp->id, 'physical_qty' => 100, 'notes' => 'Sesuai'],
            ],
        ]);

    $opname = TenantContext::run($tenant->id, fn () => StockOpname::query()->with('items')->firstOrFail());
    $opnameResponse->assertRedirect(route('gudang_farmasi.procurement.opnames.berita_acara', $opname));

    expect($opname->ba_number)->toStartWith('BA-SO/GF/')
        ->and($opname->status)->toBe('draft')
        ->and($opname->items)->toHaveCount(2);

    // View Berita Acara Stock Opname
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('gudang_farmasi.procurement.opnames.berita_acara', $opname))
        ->assertOk()
        ->assertSee($opname->ba_number)
        ->assertSee('Berita Acara Stock Opname Akhir Bulan')
        ->assertSee('apt. Dewi Lestari')
        ->assertSee('dr. Kepala Instalasi')
        ->assertSee('Rusak 5 tab');

    // 5. Finalize Stock Opname -> Adjusts StockBatch & writes OPNAME movement
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.opnames.finalize', $opname))
        ->assertRedirect(route('gudang_farmasi.procurement.opnames.berita_acara', $opname));

    TenantContext::run($tenant->id, function () use ($opname, $batchObat, $batchBmhp): void {
        expect($opname->fresh()->status)->toBe('finalized')
            ->and($opname->fresh()->finalized_at)->not->toBeNull()
            ->and($batchObat->fresh()->qty_on_hand)->toBe(195.0)
            ->and($batchBmhp->fresh()->qty_on_hand)->toBe(100.0);

        $movement = StockMovement::query()->where('movement_type', 'OPNAME')->firstOrFail();
        expect($movement->qty_change)->toBe(-5.0)
            ->and($movement->reference_type)->toBe('stock_opname')
            ->and($movement->reference_id)->toBe($opname->id);
    });
});

it('isolates procurement stock opname and items strictly between Tenant A and Tenant B', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-GF-A', 'name' => 'RS GF A', 'subdomain' => 'gfa', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-GF-B', 'name' => 'RS GF B', 'subdomain' => 'gfb', 'is_active' => true]);

    TenantContext::run($tenantA->id, function (): void {
        $wh = Warehouse::query()->create(['code' => 'GD-FARMASI', 'name' => 'Gudang Farmasi A', 'type' => 'pharmacy_warehouse']);
        $item = InventoryItem::query()->create(['sku' => 'OBT-A', 'name' => 'Obat A', 'supply_type' => 'obat', 'warehouse_scope' => 'pharmacy', 'base_uom' => 'TAB']);
        $op = StockOpname::query()->create([
            'warehouse_id' => $wh->id,
            'opname_number' => 'SO-A-1',
            'ba_number' => 'BA-SO/GF/A/001',
            'opname_date' => now()->toDateString(),
            'status' => 'draft',
        ]);
        StockOpnameItem::query()->create([
            'stock_opname_id' => $op->id,
            'inventory_item_id' => $item->id,
            'system_qty' => 10,
            'physical_qty' => 9,
            'variance_qty' => -1,
            'unit_cost' => 1000,
            'variance_value' => -1000,
        ]);
    });

    TenantContext::run($tenantB->id, function (): void {
        expect(StockOpname::query()->count())->toBe(0)
            ->and(StockOpnameItem::query()->count())->toBe(0);
    });

    TenantContext::run($tenantA->id, function (): void {
        expect(StockOpname::query()->count())->toBe(1)
            ->and(StockOpnameItem::query()->count())->toBe(1);
    });
});
