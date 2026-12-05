<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Procurement\Contracts\StockDeductionInterface;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('deducts stock in strict FEFO order, skips expired batches, and writes stock_movements', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-FEFO', 'name' => 'RS FEFO', 'subdomain' => 'fefo', 'is_active' => true]);

    TenantContext::run($tenant->id, function () use ($tenant): void {
        $wh = Warehouse::query()->create(['code' => 'DEPO-RJ', 'name' => 'Depo Rawat Jalan']);
        $item = InventoryItem::query()->create(['sku' => 'OBT-PCM', 'name' => 'Paracetamol 500mg', 'base_uom' => 'tablet']);

        // Expired batch (MUST be skipped)
        $expired = StockBatch::query()->create([
            'warehouse_id' => $wh->id, 'inventory_item_id' => $item->id,
            'batch_number' => 'B-EXP', 'expired_date' => now()->subDays(5)->toDateString(),
            'qty_on_hand' => 100, 'unit_cost' => 100,
        ]);

        // Soonest valid batch (5 units @ 500)
        $soonest = StockBatch::query()->create([
            'warehouse_id' => $wh->id, 'inventory_item_id' => $item->id,
            'batch_number' => 'B-SOON', 'expired_date' => now()->addDays(30)->toDateString(),
            'qty_on_hand' => 5, 'unit_cost' => 500,
        ]);

        // Later valid batch (20 units @ 600)
        $later = StockBatch::query()->create([
            'warehouse_id' => $wh->id, 'inventory_item_id' => $item->id,
            'batch_number' => 'B-LATER', 'expired_date' => now()->addDays(180)->toDateString(),
            'qty_on_hand' => 20, 'unit_cost' => 600,
        ]);

        $allocations = app(StockDeductionInterface::class)->deductFefo(
            warehouseId: $wh->id,
            inventoryItemId: $item->id,
            qtyNeeded: 8,
            referenceType: 'test_dispense',
            referenceId: (string) Str::uuid(),
            actorId: (string) Str::uuid(),
        );

        expect($allocations)->toHaveCount(2)
            ->and($allocations[0]['batch_id'])->toBe($soonest->id)
            ->and($allocations[0]['qty_deducted'])->toBe(5.0)
            ->and($allocations[1]['batch_id'])->toBe($later->id)
            ->and($allocations[1]['qty_deducted'])->toBe(3.0)
            ->and($expired->fresh()->qty_on_hand)->toBe(100.0)
            ->and($soonest->fresh()->qty_on_hand)->toBe(0.0)
            ->and($later->fresh()->qty_on_hand)->toBe(17.0);

        $movementsCount = DB::table(SchemaTable::name('procurement.stock_movements'))
            ->where('tenant_id', $tenant->id)
            ->count();

        expect($movementsCount)->toBe(2);
    });
});

it('rolls back completely when non-expired stock is insufficient', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-FEFO2', 'name' => 'RS FEFO 2', 'subdomain' => 'fefo2', 'is_active' => true]);

    TenantContext::run($tenant->id, function (): void {
        $wh = Warehouse::query()->create(['code' => 'DEPO-IGD', 'name' => 'Depo IGD']);
        $item = InventoryItem::query()->create(['sku' => 'OBT-INS', 'name' => 'Insulin', 'base_uom' => 'pen']);

        $batch = StockBatch::query()->create([
            'warehouse_id' => $wh->id, 'inventory_item_id' => $item->id,
            'batch_number' => 'B-01', 'expired_date' => now()->addDays(60)->toDateString(),
            'qty_on_hand' => 2, 'unit_cost' => 120000,
        ]);

        expect(function () use ($wh, $item): void {
            DB::transaction(function () use ($wh, $item): void {
                app(StockDeductionInterface::class)->deductFefo(
                    $wh->id, $item->id, 5, 'test_dispense', (string) Str::uuid(), (string) Str::uuid(),
                );
            });
        })->toThrow(RuntimeException::class);

        expect($batch->fresh()->qty_on_hand)->toBe(2.0);
    });
});
