<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Listeners;

use App\Modules\Master\Contracts\KfaSubstanceCatalogInterface;
use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Pharmacy\Domain\Enums\KfaProductType;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationIngredient;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemCreated;

/**
 * Projects newly registered `obat` supply items from Gudang Farmasi into
 * `pharmacy.medications` and `pharmacy.medication_ingredients`, linking each
 * ingredient to its global KFA BZA concept (`bza_concept_id` -> `master.terminology_concepts`).
 */
final class SyncMedicationCatalogOnSupplyItemCreated
{
    public function __construct(
        private readonly KfaSubstanceCatalogInterface $kfaSubstances,
    ) {}

    public function handle(PharmacySupplyItemCreated $event): void
    {
        if ($event->supplyType !== PharmacySupplyType::OBAT->value) {
            return;
        }

        $meta = $event->kfaMetadata;
        $resolvedIngredients = [];

        foreach (array_values($event->ingredients) as $ing) {
            $bza = null;
            if (! empty($ing['bza_concept_id'])) {
                $bza = $this->kfaSubstances->findById((string) $ing['bza_concept_id']);
            } elseif (! empty($ing['kfa_substance_code'])) {
                $bza = $this->kfaSubstances->findByCode((string) $ing['kfa_substance_code']);
            }

            $kfaCode = ! empty($ing['kfa_substance_code'])
                ? trim((string) $ing['kfa_substance_code'])
                : ($bza['code'] ?? null);
            $substanceCode = ! empty($ing['substance_code'])
                ? strtoupper(trim((string) $ing['substance_code']))
                : ($bza['substance_code'] ?? null);
            $substanceName = ! empty($ing['substance_name'])
                ? trim((string) $ing['substance_name'])
                : ($bza['display'] ?? '');

            $resolvedIngredients[] = [
                'bza_concept_id' => $bza['id'] ?? null,
                'kfa_substance_code' => $kfaCode,
                'substance_code' => $substanceCode,
                'substance_name' => $substanceName,
                'is_active' => array_key_exists('is_active', $ing) ? (bool) $ing['is_active'] : true,
                'strength_numerator_value' => $ing['strength_numerator_value'] ?? null,
                'strength_numerator_uom' => ! empty($ing['strength_numerator_uom'])
                    ? trim((string) $ing['strength_numerator_uom'])
                    : ($bza['default_uom'] ?? null),
                'strength_denominator_value' => $ing['strength_denominator_value'] ?? 1,
                'strength_denominator_uom' => ! empty($ing['strength_denominator_uom'])
                    ? trim((string) $ing['strength_denominator_uom'])
                    : null,
            ];
        }

        $primarySubstanceCode = $resolvedIngredients[0]['substance_code'] ?? null;

        $isNarcotic = (bool) ($meta['is_narcotic'] ?? false);
        $isPsychotropic = (bool) ($meta['is_psychotropic'] ?? false);
        $drugClass = ! empty($meta['drug_class'])
            ? DrugClass::tryFrom(strtoupper(trim((string) $meta['drug_class'])))
            : null;

        if ($drugClass === null) {
            $drugClass = match (true) {
                $isNarcotic => DrugClass::NARKOTIKA,
                $isPsychotropic => DrugClass::PSIKOTROPIKA,
                default => DrugClass::KERAS,
            };
        } else {
            if ($drugClass === DrugClass::NARKOTIKA) {
                $isNarcotic = true;
            } elseif ($drugClass === DrugClass::PSIKOTROPIKA) {
                $isPsychotropic = true;
            }
        }

        /** @var Medication $medication */
        $medication = Medication::query()->updateOrCreate(
            ['inventory_item_id' => $event->inventoryItemId],
            [
                'name' => $event->name,
                'substance_code' => $primarySubstanceCode,
                'kfa_code' => ! empty($meta['kfa_code']) ? trim((string) $meta['kfa_code']) : null,
                'kfa_type' => ! empty($meta['kfa_type']) ? KfaProductType::tryFrom((string) $meta['kfa_type']) : KfaProductType::POV,
                'kfa_pov_code' => ! empty($meta['kfa_pov_code']) ? trim((string) $meta['kfa_pov_code']) : null,
                'kfa_display' => ! empty($meta['kfa_display']) ? trim((string) $meta['kfa_display']) : $event->name,
                'dosage_form' => ! empty($meta['dosage_form']) ? strtoupper(trim((string) $meta['dosage_form'])) : null,
                'kfa_dosage_form_code' => ! empty($meta['kfa_dosage_form_code']) ? strtoupper(trim((string) $meta['kfa_dosage_form_code'])) : null,
                'kfa_dosage_form_name' => ! empty($meta['kfa_dosage_form_name']) ? trim((string) $meta['kfa_dosage_form_name']) : null,
                'nie_bpom' => ! empty($meta['nie_bpom']) ? strtoupper(trim((string) $meta['nie_bpom'])) : null,
                'manufacturer_id' => ! empty($meta['manufacturer_id']) ? (string) $meta['manufacturer_id'] : null,
                'manufacturer_name' => ! empty($meta['manufacturer_name']) ? trim((string) $meta['manufacturer_name']) : null,
                'is_generic' => (bool) ($meta['is_generic'] ?? true),
                'is_high_alert' => (bool) ($meta['is_high_alert'] ?? false),
                'is_lasa' => (bool) ($meta['is_lasa'] ?? false),
                'is_narcotic' => $isNarcotic,
                'is_psychotropic' => $isPsychotropic,
                'drug_class' => $drugClass,
                'is_fornas' => (bool) ($meta['is_fornas'] ?? false),
                'is_formularium_rs' => array_key_exists('is_formularium_rs', $meta) ? (bool) $meta['is_formularium_rs'] : true,
                'default_route_snomed' => ! empty($meta['default_route_snomed']) ? trim((string) $meta['default_route_snomed']) : null,
                'is_active' => true,
            ],
        );

        MedicationIngredient::query()->where('medication_id', $medication->id)->delete();

        foreach ($resolvedIngredients as $idx => $ing) {
            MedicationIngredient::query()->create(array_merge($ing, [
                'medication_id' => $medication->id,
                'sort_order' => $idx + 1,
            ]));
        }
    }
}
