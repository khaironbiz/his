<?php

declare(strict_types=1);

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Models\ChargeItem;
use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;

/**
 * Auto-Billing listener: creates granular `billing.charge_items` when Pharmacy dispatches MedicationDispensed.
 */
final class CreateChargeItemsOnMedicationDispensed
{
    private const DEFAULT_PHARMACY_MARKUP = 1.25;

    public function handle(MedicationDispensed $event): void
    {
        foreach ($event->items as $item) {
            $unitPrice = round($item['unit_cost'] * self::DEFAULT_PHARMACY_MARKUP, 2);
            $totalAmount = round($unitPrice * $item['qty'], 2);

            ChargeItem::query()->create([
                'encounter_id' => $event->encounterId,
                'source_module' => 'pharmacy',
                'source_id' => $event->dispenseId,
                'description' => 'Farmasi Dispensing',
                'qty' => $item['qty'],
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'is_billed' => false,
            ]);
        }
    }
}
