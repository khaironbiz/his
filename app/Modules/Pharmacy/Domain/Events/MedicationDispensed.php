<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Domain Event dispatched after a pharmacy dispense commits inside DB::transaction().
 * Consumed by Billing (auto-billing charge_items) & Accounting (COGS journal) in Sprint 4.
 */
final readonly class MedicationDispensed
{
    use Dispatchable;

    /**
     * @param  array<int, array{medication_request_item_id: string, qty: float, unit_cost: float}>  $items
     */
    public function __construct(
        public string $tenantId,
        public string $encounterId,
        public string $dispenseId,
        public array $items,
        public float $totalCogs,
    ) {}
}
