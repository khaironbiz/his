<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Contracts;

/**
 * Cross-module read contract for fetching KFA medication metadata & active ingredients
 * keyed by `procurement.inventory_items.id`.
 */
interface MedicationCatalogReaderInterface
{
    /**
     * @param  list<string>  $inventoryItemIds
     * @return array<string, array{
     *     medication_id: string,
     *     kfa_code: ?string,
     *     kfa_type: ?string,
     *     kfa_pov_code: ?string,
     *     kfa_display: ?string,
     *     dosage_form: ?string,
     *     kfa_dosage_form_code: ?string,
     *     kfa_dosage_form_name: ?string,
     *     nie_bpom: ?string,
     *     manufacturer_name: ?string,
     *     is_generic: bool,
     *     is_high_alert: bool,
     *     is_lasa: bool,
     *     is_narcotic: bool,
     *     is_psychotropic: bool,
     *     ingredients: list<array{
     *         bza_concept_id: ?string,
     *         kfa_substance_code: ?string,
     *         substance_code: ?string,
     *         substance_name: string,
     *         is_active: bool,
     *         formatted_strength: ?string
     *     }>
     * }>
     */
    public function getByInventoryItemIds(array $inventoryItemIds): array;
}
