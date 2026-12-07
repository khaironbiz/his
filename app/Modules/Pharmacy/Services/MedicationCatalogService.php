<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Services;

use App\Modules\Pharmacy\Contracts\MedicationCatalogReaderInterface;
use App\Modules\Pharmacy\Models\Medication;

final class MedicationCatalogService implements MedicationCatalogReaderInterface
{
    public function getByInventoryItemIds(array $inventoryItemIds): array
    {
        if ($inventoryItemIds === []) {
            return [];
        }

        $medications = Medication::query()
            ->with('ingredients')
            ->whereIn('inventory_item_id', $inventoryItemIds)
            ->get();

        $map = [];
        foreach ($medications as $med) {
            if ($med->inventory_item_id === null) {
                continue;
            }

            $map[(string) $med->inventory_item_id] = [
                'medication_id' => (string) $med->id,
                'kfa_code' => $med->kfa_code,
                'kfa_type' => $med->kfa_type?->value,
                'kfa_pov_code' => $med->kfa_pov_code,
                'kfa_display' => $med->kfa_display,
                'dosage_form' => $med->dosage_form,
                'kfa_dosage_form_code' => $med->kfa_dosage_form_code,
                'kfa_dosage_form_name' => $med->kfa_dosage_form_name,
                'nie_bpom' => $med->nie_bpom,
                'manufacturer_name' => $med->manufacturer_name,
                'is_generic' => (bool) $med->is_generic,
                'is_high_alert' => (bool) $med->is_high_alert,
                'is_lasa' => (bool) $med->is_lasa,
                'is_narcotic' => (bool) $med->is_narcotic,
                'is_psychotropic' => (bool) $med->is_psychotropic,
                'drug_class' => $med->drug_class?->value ?? 'KERAS',
                'drug_class_label' => $med->drug_class?->label() ?? 'Obat Keras',
                'drug_class_badge' => $med->drug_class?->badgeClasses() ?? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
                'is_fornas' => (bool) $med->is_fornas,
                'is_formularium_rs' => (bool) $med->is_formularium_rs,
                'default_route_snomed' => $med->default_route_snomed,
                'ingredients' => $med->ingredients->map(static fn ($ing): array => [
                    'bza_concept_id' => $ing->bza_concept_id ? (string) $ing->bza_concept_id : null,
                    'kfa_substance_code' => $ing->kfa_substance_code,
                    'substance_code' => $ing->substance_code,
                    'substance_name' => $ing->substance_name,
                    'is_active' => (bool) $ing->is_active,
                    'formatted_strength' => $ing->formattedStrength(),
                ])->values()->all(),
            ];
        }

        return $map;
    }
}
