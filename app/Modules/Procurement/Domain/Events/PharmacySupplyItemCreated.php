<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Events;

/**
 * Dispatched when a pharmacy supply item (`obat`, `alkes_habis_pakai`, `bmhp`) is created
 * in Gudang Farmasi so the Pharmacy module can synchronously project KFA drug & ingredient catalog data.
 */
final readonly class PharmacySupplyItemCreated
{
    /**
     * @param  array<string, mixed>  $kfaMetadata
     * @param  list<array{
     *     kfa_substance_code?: ?string,
     *     substance_code?: ?string,
     *     substance_name: string,
     *     is_active?: bool,
     *     strength_numerator_value?: float|int|null,
     *     strength_numerator_uom?: ?string,
     *     strength_denominator_value?: float|int|null,
     *     strength_denominator_uom?: ?string
     * }>  $ingredients
     */
    public function __construct(
        public string $inventoryItemId,
        public string $name,
        public string $supplyType,
        public array $kfaMetadata = [],
        public array $ingredients = [],
    ) {}
}
