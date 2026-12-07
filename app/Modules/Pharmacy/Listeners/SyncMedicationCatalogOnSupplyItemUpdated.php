<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Listeners;

use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemUpdated;

/**
 * Menjaga sinkronisasi `pharmacy.medications` saat Master SKU Gudang Farmasi diperbarui.
 */
final class SyncMedicationCatalogOnSupplyItemUpdated
{
    public function handle(PharmacySupplyItemUpdated $event): void
    {
        if ($event->supplyType !== PharmacySupplyType::OBAT->value) {
            return;
        }

        /** @var Medication|null $med */
        $med = Medication::query()->where('inventory_item_id', $event->inventoryItemId)->first();
        if ($med === null) {
            return;
        }

        $meta = $event->kfaMetadata;
        $updates = [
            'name' => $event->name,
            'kfa_display' => $meta['kfa_display'] ?? $event->name,
            'is_active' => $event->isActive,
        ];

        if (array_key_exists('kfa_code', $meta)) {
            $updates['kfa_code'] = $meta['kfa_code'] ?: null;
        }
        if (array_key_exists('kfa_type', $meta) && ! empty($meta['kfa_type'])) {
            $updates['kfa_type'] = $meta['kfa_type'];
        }
        if (array_key_exists('kfa_pov_code', $meta)) {
            $updates['kfa_pov_code'] = $meta['kfa_pov_code'] ?: null;
        }
        if (array_key_exists('kfa_display', $meta)) {
            $updates['kfa_display'] = $meta['kfa_display'] ?: $event->name;
        }
        if (array_key_exists('manufacturer_id', $meta)) {
            $updates['manufacturer_id'] = $meta['manufacturer_id'] ?: null;
        }
        if (array_key_exists('manufacturer_name', $meta)) {
            $updates['manufacturer_name'] = $meta['manufacturer_name'] ?: null;
        }
        if (array_key_exists('nie_bpom', $meta)) {
            $updates['nie_bpom'] = $meta['nie_bpom'] ?: null;
        }
        if (array_key_exists('drug_class', $meta) && ! empty($meta['drug_class'])) {
            $drugClass = DrugClass::tryFrom(strtoupper(trim((string) $meta['drug_class'])));
            if ($drugClass !== null) {
                $updates['drug_class'] = $drugClass->value;
                $updates['is_narcotic'] = $drugClass === DrugClass::NARKOTIKA;
                $updates['is_psychotropic'] = $drugClass === DrugClass::PSIKOTROPIKA;
            }
        }
        if (array_key_exists('is_fornas', $meta)) {
            $updates['is_fornas'] = (bool) $meta['is_fornas'];
        }
        if (array_key_exists('is_formularium_rs', $meta)) {
            $updates['is_formularium_rs'] = (bool) $meta['is_formularium_rs'];
        }

        $med->update($updates);
    }
}
