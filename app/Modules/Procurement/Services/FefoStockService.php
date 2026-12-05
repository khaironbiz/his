<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Contracts\StockDeductionInterface;
use App\Modules\Procurement\Models\StockBatch;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Atomic FEFO stock deduction.
 *
 * On PostgreSQL 16, delegates directly to PL/pgSQL `procurement.fn_deduct_stock_fefo`
 * (`FOR UPDATE` row locking). On SQLite (automated tests), executes identical FEFO logic.
 */
final class FefoStockService implements StockDeductionInterface
{
    public function deductFefo(
        string $warehouseId,
        string $inventoryItemId,
        float $qtyNeeded,
        string $referenceType,
        string $referenceId,
        string $actorId,
    ): array {
        if ($qtyNeeded <= 0) {
            throw new RuntimeException('Quantity needed must be greater than zero.');
        }

        $tenantId = (string) TenantContext::id();

        if (SchemaTable::isPostgres()) {
            $rows = DB::select(
                'SELECT batch_id, qty_deducted, unit_cost FROM procurement.fn_deduct_stock_fefo(?, ?, ?, ?, ?, ?, ?)',
                [$tenantId, $warehouseId, $inventoryItemId, $qtyNeeded, $referenceType, $referenceId, $actorId],
            );

            return array_map(static fn (object $r): array => [
                'batch_id' => (string) $r->batch_id,
                'qty_deducted' => (float) $r->qty_deducted,
                'unit_cost' => (float) $r->unit_cost,
            ], $rows);
        }

        // Cross-driver equivalent for SQLite in-memory tests
        $remaining = $qtyNeeded;
        $allocations = [];
        $today = now()->toDateString();

        $batches = StockBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->where('inventory_item_id', $inventoryItemId)
            ->where('qty_on_hand', '>', 0)
            ->where(function ($q) use ($today): void {
                $q->whereNull('expired_date')->orWhere('expired_date', '>=', $today);
            })
            ->orderByRaw('CASE WHEN expired_date IS NULL THEN 1 ELSE 0 END ASC, expired_date ASC, created_at ASC')
            ->lockForUpdate()
            ->get();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($batch->qty_on_hand, $remaining);
            $batch->forceFill(['qty_on_hand' => $batch->qty_on_hand - $take])->save();

            DB::table(SchemaTable::name('procurement.stock_movements'))->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouseId,
                'inventory_item_id' => $inventoryItemId,
                'stock_batch_id' => $batch->id,
                'movement_type' => 'OUT_DISPENSE',
                'qty_change' => -$take,
                'unit_cost' => $batch->unit_cost,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'created_by' => $actorId,
                'created_at' => now(),
            ]);

            $remaining -= $take;
            $allocations[] = [
                'batch_id' => $batch->id,
                'qty_deducted' => $take,
                'unit_cost' => (float) $batch->unit_cost,
            ];
        }

        if ($remaining > 0.0001) {
            throw new RuntimeException("Insufficient non-expired stock for item {$inventoryItemId}, short by {$remaining}.");
        }

        return $allocations;
    }
}
