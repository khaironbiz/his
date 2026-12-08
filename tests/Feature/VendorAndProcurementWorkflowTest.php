<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Procurement\Domain\Enums\PharmacyOrderType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Enums\VendorDistributionType;
use App\Modules\Procurement\Domain\Events\GoodsReceiptPosted;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\VendorManufacturer;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\RoleNavigationBuilder;
use App\Shared\Support\TenantContext;
use Database\Seeders\IamSeeder;
use Illuminate\Support\Facades\Event;

it('allows gudang_farmasi and pengadaan to manage PBF suppliers with multiple manufacturers and restricts PO/SP strictly to pengadaan', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-DEMO',
        'name' => 'RS Demo',
        'subdomain' => 'demo',
        'is_active' => true,
    ]);

    (new IamSeeder)->run();

    $gfUser = setupClinicalActor($tenant, 'gudang_farmasi', 'gf.pbf');
    $pengadaanUser = setupClinicalActor($tenant, 'pengadaan', 'pgd.pbf');
    $adminUser = setupClinicalActor($tenant, 'admin', 'adm.pbf');
    $dokterUser = setupClinicalActor($tenant, 'dokter', 'dr.pbf');

    // Create 2 manufacturers under tenant
    [$mfrKalbe, $mfrSanbe] = TenantContext::run($tenant->id, static function (): array {
        return [
            Manufacturer::query()->create(['code' => 'MFR-KLB', 'name' => 'PT Kalbe Farma Tbk', 'type' => 'pharma', 'is_active' => true]),
            Manufacturer::query()->create(['code' => 'MFR-SNB', 'name' => 'PT Sanbe Farma', 'type' => 'pharma', 'is_active' => true]),
        ];
    });

    // 1. Gudang Farmasi creates a PBF supplier with initial manufacturers
    $this->actingAs($gfUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('gudang_farmasi.procurement.vendors.store'), [
            'code' => 'PBF-ENS01',
            'name' => 'PT Enseval Putera Megatrading Tbk',
            'type' => 'pbf',
            'pbf_license_number' => 'PBF-2026-001',
            'pbf_license_expired_at' => now()->addYear()->toDateString(),
            'cdob_certificate_number' => 'CDOB-2026-001',
            'cdob_expired_at' => now()->addYear()->toDateString(),
            'pharmacist_name' => 'apt. Budi Santoso',
            'payment_term_days' => 45,
            'manufacturer_ids' => [$mfrKalbe->id],
        ])
        ->assertRedirect();

    $vendor = TenantContext::run($tenant->id, static fn () => Vendor::query()->where('code', 'PBF-ENS01')->firstOrFail());

    // 2. Pengadaan maps a second manufacturer to the same PBF (1 PBF -> multiple Manufacturers)
    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.vendors.manufacturers.attach', $vendor), [
            'manufacturer_id' => $mfrSanbe->id,
            'distribution_type' => VendorDistributionType::PRINCIPAL->value,
            'appointment_letter_number' => 'LOA-SNB-2026-09',
            'valid_until' => now()->addYear()->toDateString(),
            'default_discount_pct' => 7.5,
            'lead_time_days' => 2,
            'is_primary' => true,
        ])
        ->assertRedirect();

    TenantContext::run($tenant->id, static function () use ($vendor, $mfrKalbe, $mfrSanbe): void {
        $mappings = VendorManufacturer::query()->where('vendor_id', $vendor->id)->get();
        expect($mappings)->toHaveCount(2)
            ->and($mappings->pluck('manufacturer_id')->all())->toContain((string) $mfrKalbe->id, (string) $mfrSanbe->id);
    });

    // 3. Exclusive RBAC for PO/SP: ONLY `pengadaan` is allowed; `gudang_farmasi`, `admin`, and `dokter` get 403
    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('pengadaan.procurement.orders.index'))
        ->assertOk()
        ->assertSee('Order Pembelian (PO) &amp; Surat Pesanan (SP)', false);

    foreach ([$gfUser, $adminUser, $dokterUser] as $forbiddenActor) {
        $this->actingAs($forbiddenActor)->withHeader('X-Tenant-Code', $tenant->code)
            ->get(route('pengadaan.procurement.orders.index'))
            ->assertForbidden();
    }

    // 4. Sidebar menu separation check
    TenantContext::run($tenant->id, static function () use ($gfUser, $pengadaanUser): void {
        $gfNav = RoleNavigationBuilder::forUser($gfUser);
        $pgdNav = RoleNavigationBuilder::forUser($pengadaanUser);

        $gfLabels = collect($gfNav)
            ->whereIn('group', ['Stok & Transaksi', 'Master Logistik'])
            ->flatMap(static fn (array $section): array => array_column($section['items'], 'label'))
            ->values()
            ->all();

        expect($gfLabels)->toContain('Master Pemasok (PBF)', 'Usulan Pembelian (PR)')
            ->not->toContain('Order Barang (PO)');

        $pgdGroup = collect($pgdNav)->firstWhere('group', 'Unit Pengadaan');
        $pgdLabels = array_column($pgdGroup['items'] ?? [], 'label');

        expect($pgdLabels)->toContain('Usulan Pembelian (PR)', 'Order Pembelian (PO/SP)', 'Master Pemasok (PBF)');
    });
});

it('hard-blocks PO creation when PBF is not an active distributor of the item manufacturer or when PBF license is expired', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BLK', 'name' => 'RS Hard Block', 'subdomain' => 'blk', 'is_active' => true]);
    $pengadaanUser = setupClinicalActor($tenant, 'pengadaan', 'pgd.blk');

    [$mfrA, $mfrB, $pbfOnlyA, $pbfExpired, $itemA, $itemB] = TenantContext::run($tenant->id, static function (): array {
        $mfrA = Manufacturer::query()->create(['code' => 'MFR-A', 'name' => 'PT Pharma Alpha', 'type' => 'pharma', 'is_active' => true]);
        $mfrB = Manufacturer::query()->create(['code' => 'MFR-B', 'name' => 'PT Pharma Beta', 'type' => 'pharma', 'is_active' => true]);

        $pbfOnlyA = Vendor::query()->create([
            'code' => 'PBF-A',
            'name' => 'PT Distributor Alpha',
            'type' => 'pbf',
            'pbf_license_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);
        VendorManufacturer::query()->create([
            'vendor_id' => $pbfOnlyA->id,
            'manufacturer_id' => $mfrA->id,
            'distribution_type' => 'authorized',
            'is_active' => true,
        ]);

        $pbfExpired = Vendor::query()->create([
            'code' => 'PBF-EXP',
            'name' => 'PT Distributor Kedaluwarsa',
            'type' => 'pbf',
            'cdob_expired_at' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);
        VendorManufacturer::query()->create([
            'vendor_id' => $pbfExpired->id,
            'manufacturer_id' => $mfrA->id,
            'distribution_type' => 'authorized',
            'is_active' => true,
        ]);

        $itemA = InventoryItem::query()->create([
            'sku' => 'OBT-A01',
            'name' => 'Obat Alpha 500mg',
            'manufacturer_id' => $mfrA->id,
            'supply_type' => PharmacySupplyType::OBAT->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'TAB',
            'is_active' => true,
        ]);

        $itemB = InventoryItem::query()->create([
            'sku' => 'OBT-B01',
            'name' => 'Obat Beta 250mg',
            'manufacturer_id' => $mfrB->id,
            'supply_type' => PharmacySupplyType::OBAT->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'CAP',
            'is_active' => true,
        ]);

        return [$mfrA, $mfrB, $pbfOnlyA, $pbfExpired, $itemA, $itemB];
    });

    // 1. Hard block: ordering itemB (Manufacturer B) from PBF that only distributes Manufacturer A
    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.orders.store'), [
            'vendor_id' => $pbfOnlyA->id,
            'order_type' => PharmacyOrderType::REGULAR->value,
            'items' => [
                ['inventory_item_id' => $itemA->id, 'qty' => 50, 'unit_price' => 1000],
                ['inventory_item_id' => $itemB->id, 'qty' => 50, 'unit_price' => 2000],
            ],
        ])
        ->assertSessionHasErrors('items.1.inventory_item_id');

    // 2. Hard block: ordering from PBF with expired CDOB certificate
    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.orders.store'), [
            'vendor_id' => $pbfExpired->id,
            'items' => [
                ['inventory_item_id' => $itemA->id, 'qty' => 50, 'unit_price' => 1000],
            ],
        ])
        ->assertSessionHasErrors('vendor_id');

    // Ensure 0 POs were persisted after hard blocks
    TenantContext::run($tenant->id, static function (): void {
        expect(PurchaseOrder::query()->count())->toBe(0);
    });

    // 3. Map Manufacturer B to PBF-A -> now multi-manufacturer PO succeeds!
    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.vendors.manufacturers.attach', $pbfOnlyA), [
            'manufacturer_id' => $mfrB->id,
            'distribution_type' => VendorDistributionType::AUTHORIZED->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('pengadaan.procurement.orders.store'), [
            'vendor_id' => $pbfOnlyA->id,
            'order_type' => PharmacyOrderType::REGULAR->value,
            'items' => [
                ['inventory_item_id' => $itemA->id, 'qty' => 50, 'unit_price' => 1000],
                ['inventory_item_id' => $itemB->id, 'qty' => 50, 'unit_price' => 2000],
            ],
        ])
        ->assertRedirect(route('pengadaan.procurement.orders.index'));

    TenantContext::run($tenant->id, static function (): void {
        $po = PurchaseOrder::query()->firstOrFail();
        expect($po->total_amount)->toBe(150000.0)
            ->and($po->status)->toBe('ordered');
    });
});

it('executes full PR -> Approval -> PO/SP -> Partial GRN -> Full GRN flow and enforces multi-tenant isolation', function (): void {
    Event::fake([GoodsReceiptPosted::class]);

    $tenantA = Tenant::query()->create(['code' => 'RS-PR-A', 'name' => 'RS Tenant A', 'subdomain' => 'pra', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-PR-B', 'name' => 'RS Tenant B', 'subdomain' => 'prb', 'is_active' => true]);

    $gfA = setupClinicalActor($tenantA, 'gudang_farmasi', 'gf.a');
    $pgdA = setupClinicalActor($tenantA, 'pengadaan', 'pgd.a');
    $pgdB = setupClinicalActor($tenantB, 'pengadaan', 'pgd.b');

    [$whA, $vendorA, $itemA] = TenantContext::run($tenantA->id, static function (): array {
        $wh = Warehouse::query()->create(['code' => 'GD-FARMASI', 'name' => 'Gudang Farmasi Pusat', 'type' => 'pharmacy_warehouse', 'is_active' => true]);
        $mfr = Manufacturer::query()->create(['code' => 'MFR-KF', 'name' => 'PT Kimia Farma', 'type' => 'pharma', 'is_active' => true]);
        $vendor = Vendor::query()->create(['code' => 'PBF-KF', 'name' => 'PT Kimia Farma Trading', 'type' => 'pbf', 'payment_term_days' => 30, 'is_active' => true]);
        VendorManufacturer::query()->create(['vendor_id' => $vendor->id, 'manufacturer_id' => $mfr->id, 'distribution_type' => 'principal', 'is_primary' => true, 'is_active' => true]);
        $item = InventoryItem::query()->create([
            'sku' => 'OBT-PCM500',
            'name' => 'Paracetamol 500mg Tablet',
            'manufacturer_id' => $mfr->id,
            'supply_type' => PharmacySupplyType::OBAT->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'TAB',
            'reorder_point' => 100,
            'is_active' => true,
        ]);

        return [$wh, $vendor, $item];
    });

    // 1. Gudang Farmasi submits PR
    $this->actingAs($gfA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('gudang_farmasi.procurement.requisitions.store'), [
            'warehouse_id' => $whA->id,
            'priority' => 'urgent',
            'items' => [
                ['inventory_item_id' => $itemA->id, 'qty_requested' => 100],
            ],
        ])
        ->assertRedirect(route('gudang_farmasi.procurement.requisitions.index'));

    $prA = TenantContext::run($tenantA->id, static fn () => PurchaseRequisition::query()->firstOrFail());
    expect($prA->status)->toBe('submitted');

    // 2. Pengadaan approves PR
    $this->actingAs($pgdA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('pengadaan.procurement.requisitions.approve', $prA))
        ->assertRedirect();

    expect(TenantContext::run($tenantA->id, static fn () => $prA->fresh()->status))->toBe('approved');

    // 3. Pengadaan converts PR to PO/SP
    $this->actingAs($pgdA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('pengadaan.procurement.orders.store'), [
            'vendor_id' => $vendorA->id,
            'purchase_requisition_id' => $prA->id,
            'warehouse_id' => $whA->id,
            'order_type' => PharmacyOrderType::REGULAR->value,
            'items' => [
                ['inventory_item_id' => $itemA->id, 'qty' => 100, 'unit_price' => 300],
            ],
        ])
        ->assertRedirect(route('pengadaan.procurement.orders.index'));

    $poA = TenantContext::run($tenantA->id, static fn () => PurchaseOrder::query()->firstOrFail());
    expect(TenantContext::run($tenantA->id, static fn () => $prA->fresh()->status))->toBe('ordered');

    // 4. Gudang Farmasi receives partial GRN (40 of 100) -> PO becomes `partially_received`
    $this->actingAs($gfA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('gudang_farmasi.procurement.receipts.store'), [
            'warehouse_id' => $whA->id,
            'vendor_id' => $vendorA->id,
            'purchase_order_id' => $poA->id,
            'vendor_invoice_number' => 'INV-PART-1',
            'items' => [
                [
                    'inventory_item_id' => $itemA->id,
                    'batch_number' => 'B-PCM-01',
                    'expired_date' => now()->addYear()->toDateString(),
                    'qty_received' => 40,
                    'unit_cost' => 300,
                ],
            ],
        ])
        ->assertRedirect(route('gudang_farmasi.procurement.receipts.index'));

    expect(TenantContext::run($tenantA->id, static fn () => $poA->fresh()->status))->toBe('partially_received');

    // 5. Gudang Farmasi receives remaining 60 -> PO becomes `received`
    $this->actingAs($gfA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('gudang_farmasi.procurement.receipts.store'), [
            'warehouse_id' => $whA->id,
            'vendor_id' => $vendorA->id,
            'purchase_order_id' => $poA->id,
            'vendor_invoice_number' => 'INV-PART-2',
            'items' => [
                [
                    'inventory_item_id' => $itemA->id,
                    'batch_number' => 'B-PCM-02',
                    'expired_date' => now()->addYear()->toDateString(),
                    'qty_received' => 60,
                    'unit_cost' => 300,
                ],
            ],
        ])
        ->assertRedirect(route('gudang_farmasi.procurement.receipts.index'));

    expect(TenantContext::run($tenantA->id, static fn () => $poA->fresh()->status))->toBe('received');
    Event::assertDispatchedTimes(GoodsReceiptPosted::class, 2);

    // 6. Multi-Tenant Isolation: Tenant B cannot view Tenant A's vendor or print Tenant A's PO
    $this->actingAs($pgdB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('pengadaan.procurement.vendors.show', $vendorA))
        ->assertNotFound();

    $this->actingAs($pgdB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('pengadaan.procurement.orders.print', $poA))
        ->assertNotFound();
});

it('searches orderable pharmacy items on /pengadaan/procurement/orders with minimum 3 characters and distributor status', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-SRC', 'name' => 'RS Search Item', 'subdomain' => 'src', 'is_active' => true]);
    $pengadaanUser = setupClinicalActor($tenant, 'pengadaan', 'pgd.src');

    [$vendor, $itemValid, $itemBlocked] = TenantContext::run($tenant->id, static function (): array {
        $mfrValid = Manufacturer::query()->create(['code' => 'MFR-V', 'name' => 'PT Valid Farma', 'type' => 'pharma', 'is_active' => true]);
        $mfrOther = Manufacturer::query()->create(['code' => 'MFR-O', 'name' => 'PT Lain Farma', 'type' => 'pharma', 'is_active' => true]);
        $vendor = Vendor::query()->create(['code' => 'PBF-V', 'name' => 'PT PBF Valid', 'type' => 'pbf', 'is_active' => true]);
        VendorManufacturer::query()->create(['vendor_id' => $vendor->id, 'manufacturer_id' => $mfrValid->id, 'distribution_type' => 'principal', 'is_active' => true]);

        $itemValid = InventoryItem::query()->create([
            'sku' => 'OBT-AMOX500',
            'name' => 'Amoxicillin 500mg Kaplet',
            'manufacturer_id' => $mfrValid->id,
            'supply_type' => PharmacySupplyType::OBAT->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'TAB',
            'avg_cost' => 850,
            'is_active' => true,
        ]);

        $itemBlocked = InventoryItem::query()->create([
            'sku' => 'OBT-AMOX250',
            'name' => 'Amoxicillin 250mg Sirup',
            'manufacturer_id' => $mfrOther->id,
            'supply_type' => PharmacySupplyType::OBAT->value,
            'warehouse_scope' => 'pharmacy',
            'base_uom' => 'BTL',
            'avg_cost' => 12000,
            'is_active' => true,
        ]);

        return [$vendor, $itemValid, $itemBlocked];
    });

    // < 3 chars returns empty data
    $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->getJson(route('pengadaan.procurement.orders.items.search', ['q' => 'am', 'vendor_id' => $vendor->id]))
        ->assertOk()
        ->assertJsonPath('meta.min_length', 3)
        ->assertJsonCount(0, 'data');

    // >= 3 chars returns matching items with distributor validity flag
    $response = $this->actingAs($pengadaanUser)->withHeader('X-Tenant-Code', $tenant->code)
        ->getJson(route('pengadaan.procurement.orders.items.search', ['q' => 'amox', 'vendor_id' => $vendor->id]))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $byId = collect($response->json('data'))->keyBy('id');
    expect($byId[(string) $itemValid->id]['is_distributor_valid'])->toBeTrue()
        ->and($byId[(string) $itemBlocked->id]['is_distributor_valid'])->toBeFalse();
});
