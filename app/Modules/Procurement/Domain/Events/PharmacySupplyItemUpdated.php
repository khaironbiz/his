<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Events;

/**
 * Event domain ketika item SKU farmasi diperbarui agar katalog `pharmacy.medications`
 * tetap tersinkronisasi tanpa cross-module Eloquent mutation.
 */
final readonly class PharmacySupplyItemUpdated
{
    /**
     * @param  array<string, mixed>  $kfaMetadata
     */
    public function __construct(
        public string $inventoryItemId,
        public string $name,
        public string $supplyType,
        public bool $isActive,
        public array $kfaMetadata = [],
    ) {}
}
