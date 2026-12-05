<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Contracts;

/**
 * Cross-module contract for atomic FEFO (First Expired, First Out) stock deduction.
 */
interface StockDeductionInterface
{
    /**
     * Deduct non-expired stock in FEFO order and record immutable stock_movements.
     *
     * @return array<int, array{batch_id: string, qty_deducted: float, unit_cost: float}>
     */
    public function deductFefo(
        string $warehouseId,
        string $inventoryItemId,
        float $qtyNeeded,
        string $referenceType,
        string $referenceId,
        string $actorId,
    ): array;
}
