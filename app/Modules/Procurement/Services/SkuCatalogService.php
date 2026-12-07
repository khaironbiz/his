<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Enums\StorageCondition;
use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemCreated;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemUpdated;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Modules\Procurement\Models\ItemCategory;
use App\Modules\Procurement\Models\ItemUom;
use App\Modules\Procurement\Models\Manufacturer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SkuCatalogService
{
    /**
     * @return Collection<int, InventoryItem>
     */
    public function listByScope(
        WarehouseScope $scope,
        ?string $search = null,
        ?string $categoryId = null,
        ?string $status = null,
    ): Collection {
        $query = InventoryItem::query()
            ->with(['category', 'manufacturer', 'uoms', 'barcodes'])
            ->where('warehouse_scope', $scope->value);

        if (is_string($categoryId) && $categoryId !== '') {
            $query->where('item_category_id', $categoryId);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $pattern = '%'.mb_strtolower($trimmed).'%';
            $query->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(kfa_code, \'\')) LIKE ?', [$pattern])
                    ->orWhereHas('barcodes', static fn ($bq) => $bq->whereRaw('LOWER(barcode_value) LIKE ?', [$pattern]));
            });
        }

        return $query->orderBy('sku')->get();
    }

    /**
     * Menghasilkan kode SKU otomatis format `<PREFIX>-00001` per tenant.
     */
    public function generateNextSku(WarehouseScope $scope, ?string $categoryId = null, ?string $supplyType = null): string
    {
        $prefix = null;

        if ($categoryId !== null && $categoryId !== '') {
            /** @var ItemCategory|null $cat */
            $cat = ItemCategory::query()->find($categoryId);
            if ($cat !== null && ! empty($cat->sku_prefix)) {
                $prefix = strtoupper(trim((string) $cat->sku_prefix));
            }
        }

        if ($prefix === null || $prefix === '') {
            $prefix = match ($supplyType) {
                PharmacySupplyType::OBAT->value => 'OBT',
                PharmacySupplyType::ALKES_HABIS_PAKAI->value => 'ALK',
                PharmacySupplyType::BMHP->value => 'BMHP',
                'umum' => 'UMM',
                'gizi' => 'GIZ',
                default => $scope->defaultPrefix(),
            };
        }

        $existingSkus = InventoryItem::query()
            ->where('sku', 'LIKE', $prefix.'-%')
            ->pluck('sku');

        $maxSeq = 0;
        $regex = '/^'.preg_quote($prefix, '/').'-(\d+)$/';
        foreach ($existingSkus as $existingSku) {
            if (preg_match($regex, (string) $existingSku, $matches) === 1) {
                $seq = (int) $matches[1];
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $next = $maxSeq + 1;
        $candidate = sprintf('%s-%05d', $prefix, $next);

        while (InventoryItem::query()->where('sku', $candidate)->exists()) {
            $next++;
            $candidate = sprintf('%s-%05d', $prefix, $next);
        }

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(WarehouseScope $scope, array $data): InventoryItem
    {
        $supplyType = (string) ($data['supply_type'] ?? $scope->allowedSupplyTypes()[0]);
        if (! in_array($supplyType, $scope->allowedSupplyTypes(), true)) {
            throw ValidationException::withMessages([
                'supply_type' => "Jenis barang tidak sesuai untuk ruang lingkup {$scope->label()}.",
            ]);
        }

        $ingredients = array_values(array_filter(
            $data['ingredients'] ?? [],
            static fn (array $ing): bool => ! empty(trim((string) ($ing['substance_name'] ?? ''))),
        ));

        if ($scope === WarehouseScope::PHARMACY && $supplyType === PharmacySupplyType::OBAT->value && $ingredients === []) {
            throw ValidationException::withMessages([
                'ingredients' => 'Setiap SKU Obat wajib memiliki minimal 1 komposisi zat aktif sesuai standar KFA.',
            ]);
        }

        return DB::transaction(function () use ($scope, $data, $supplyType, $ingredients): InventoryItem {
            $categoryId = ! empty($data['item_category_id']) ? (string) $data['item_category_id'] : null;
            $rawSku = trim((string) ($data['sku'] ?? ''));
            $sku = $rawSku !== ''
                ? strtoupper($rawSku)
                : $this->generateNextSku($scope, $categoryId, $supplyType);

            $manufacturerId = ! empty($data['manufacturer_id']) ? (string) $data['manufacturer_id'] : null;
            $manufacturerName = ! empty($data['manufacturer_name']) ? trim((string) $data['manufacturer_name']) : null;
            if ($manufacturerId !== null) {
                $manufacturer = Manufacturer::query()->find($manufacturerId);
                if ($manufacturer !== null) {
                    $manufacturerName = $manufacturer->name;
                }
            }

            $storageCondition = ! empty($data['storage_condition']) && in_array($data['storage_condition'], StorageCondition::values(), true)
                ? (string) $data['storage_condition']
                : StorageCondition::AMBIENT->value;

            /** @var InventoryItem $item */
            $item = InventoryItem::query()->create([
                'item_category_id' => $categoryId,
                'manufacturer_id' => $manufacturerId,
                'supply_type' => $supplyType,
                'warehouse_scope' => $scope->value,
                'sku' => $sku,
                'kfa_code' => ! empty($data['kfa_code']) ? trim((string) $data['kfa_code']) : null,
                'name' => trim((string) $data['name']),
                'base_uom' => strtoupper(trim((string) $data['base_uom'])),
                'storage_condition' => $storageCondition,
                'description' => ! empty($data['description']) ? trim((string) $data['description']) : null,
                'min_stock' => (float) ($data['min_stock'] ?? 0),
                'reorder_point' => (float) ($data['reorder_point'] ?? 0),
                'avg_cost' => (float) ($data['avg_cost'] ?? 0),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            if ($scope === WarehouseScope::PHARMACY && $supplyType === PharmacySupplyType::OBAT->value) {
                event(new PharmacySupplyItemCreated(
                    inventoryItemId: (string) $item->id,
                    name: $item->name,
                    supplyType: $item->supply_type,
                    kfaMetadata: [
                        'kfa_code' => $data['kfa_code'] ?? null,
                        'kfa_type' => $data['kfa_type'] ?? 'poa',
                        'kfa_pov_code' => $data['kfa_pov_code'] ?? null,
                        'kfa_display' => $data['kfa_display'] ?? $item->name,
                        'dosage_form' => $data['dosage_form'] ?? null,
                        'nie_bpom' => $data['nie_bpom'] ?? null,
                        'manufacturer_id' => $manufacturerId,
                        'manufacturer_name' => $manufacturerName,
                        'drug_class' => $data['drug_class'] ?? null,
                        'is_fornas' => (bool) ($data['is_fornas'] ?? false),
                        'is_formularium_rs' => array_key_exists('is_formularium_rs', $data) ? (bool) $data['is_formularium_rs'] : true,
                    ],
                    ingredients: $ingredients,
                ));
            }

            return $item->load(['category', 'manufacturer', 'uoms', 'barcodes']);
        });
    }

    /**
     * Memperbarui Master SKU dengan proteksi kunci `sku` & `base_uom` bila sudah ada riwayat transaksi.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(InventoryItem $item, WarehouseScope $scope, array $data): InventoryItem
    {
        abort_unless($item->warehouse_scope === $scope->value, 404);

        $hasHistory = $item->hasTransactionHistory();
        $incomingSku = strtoupper(trim((string) ($data['sku'] ?? $item->sku)));
        $incomingBaseUom = strtoupper(trim((string) ($data['base_uom'] ?? $item->base_uom)));

        if ($hasHistory && $incomingSku !== strtoupper((string) $item->sku)) {
            throw ValidationException::withMessages([
                'sku' => 'Kode SKU dikunci (read-only) karena item sudah pernah digunakan pada transaksi (PO/GRN/Stok).',
            ]);
        }

        if ($hasHistory && $incomingBaseUom !== strtoupper((string) $item->base_uom)) {
            throw ValidationException::withMessages([
                'base_uom' => 'Satuan terkecil (Base UOM) dikunci karena item sudah memiliki riwayat transaksi stok.',
            ]);
        }

        return DB::transaction(function () use ($item, $scope, $data, $incomingSku, $incomingBaseUom): InventoryItem {
            $manufacturerId = array_key_exists('manufacturer_id', $data)
                ? (! empty($data['manufacturer_id']) ? (string) $data['manufacturer_id'] : null)
                : $item->manufacturer_id;

            $manufacturerName = null;
            if ($manufacturerId !== null) {
                $manufacturer = Manufacturer::query()->find($manufacturerId);
                $manufacturerName = $manufacturer?->name;
            }

            $storageCondition = ! empty($data['storage_condition']) && in_array($data['storage_condition'], StorageCondition::values(), true)
                ? (string) $data['storage_condition']
                : ($item->storage_condition ?? StorageCondition::AMBIENT->value);

            $item->update([
                'sku' => $incomingSku,
                'name' => trim((string) $data['name']),
                'item_category_id' => array_key_exists('item_category_id', $data)
                    ? (! empty($data['item_category_id']) ? (string) $data['item_category_id'] : null)
                    : $item->item_category_id,
                'manufacturer_id' => $manufacturerId,
                'kfa_code' => array_key_exists('kfa_code', $data)
                    ? (! empty($data['kfa_code']) ? trim((string) $data['kfa_code']) : null)
                    : $item->kfa_code,
                'base_uom' => $incomingBaseUom,
                'storage_condition' => $storageCondition,
                'description' => array_key_exists('description', $data)
                    ? (! empty($data['description']) ? trim((string) $data['description']) : null)
                    : $item->description,
                'min_stock' => array_key_exists('min_stock', $data) ? (float) $data['min_stock'] : (float) $item->min_stock,
                'reorder_point' => array_key_exists('reorder_point', $data) ? (float) $data['reorder_point'] : (float) $item->reorder_point,
                'avg_cost' => array_key_exists('avg_cost', $data) ? (float) $data['avg_cost'] : (float) $item->avg_cost,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $item->is_active,
            ]);

            if ($scope === WarehouseScope::PHARMACY && $item->supply_type === PharmacySupplyType::OBAT->value) {
                $kfaMeta = [
                    'kfa_code' => $item->kfa_code,
                    'manufacturer_id' => $manufacturerId,
                    'manufacturer_name' => $manufacturerName,
                ];
                foreach (['kfa_type', 'kfa_pov_code', 'kfa_display', 'nie_bpom', 'drug_class', 'is_fornas', 'is_formularium_rs'] as $key) {
                    if (array_key_exists($key, $data)) {
                        $kfaMeta[$key] = $data[$key];
                    }
                }

                event(new PharmacySupplyItemUpdated(
                    inventoryItemId: (string) $item->id,
                    name: $item->name,
                    supplyType: (string) $item->supply_type,
                    isActive: (bool) $item->is_active,
                    kfaMetadata: $kfaMeta,
                ));
            }

            return $item->fresh(['category', 'manufacturer', 'uoms', 'barcodes']);
        });
    }

    public function toggleStatus(InventoryItem $item, WarehouseScope $scope): InventoryItem
    {
        abort_unless($item->warehouse_scope === $scope->value, 404);

        $item->update(['is_active' => ! $item->is_active]);

        return $item->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveUom(InventoryItem $item, WarehouseScope $scope, array $data): ItemUom
    {
        abort_unless($item->warehouse_scope === $scope->value, 404);

        $uomName = strtoupper(trim((string) $data['uom_name']));
        if ($uomName === strtoupper((string) $item->base_uom)) {
            throw ValidationException::withMessages([
                'uom_name' => "Satuan {$uomName} sudah menjadi satuan terkecil (Base UOM) item ini.",
            ]);
        }

        $factor = (float) ($data['conversion_factor'] ?? 0);
        if ($factor <= 0) {
            throw ValidationException::withMessages([
                'conversion_factor' => 'Faktor konversi UOM harus lebih besar dari 0.',
            ]);
        }

        return DB::transaction(function () use ($item, $uomName, $factor, $data): ItemUom {
            $isPurchase = (bool) ($data['is_purchase_uom'] ?? false);
            $isDispense = (bool) ($data['is_dispense_uom'] ?? false);

            if ($isPurchase) {
                ItemUom::query()
                    ->where('inventory_item_id', $item->id)
                    ->where('uom_name', '!=', $uomName)
                    ->update(['is_purchase_uom' => false]);
            }

            if ($isDispense) {
                ItemUom::query()
                    ->where('inventory_item_id', $item->id)
                    ->where('uom_name', '!=', $uomName)
                    ->update(['is_dispense_uom' => false]);
            }

            /** @var ItemUom $uom */
            $uom = ItemUom::query()->updateOrCreate(
                [
                    'inventory_item_id' => $item->id,
                    'uom_name' => $uomName,
                ],
                [
                    'conversion_factor' => $factor,
                    'is_purchase_uom' => $isPurchase,
                    'is_dispense_uom' => $isDispense,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                ],
            );

            return $uom;
        });
    }

    public function deleteUom(InventoryItem $item, WarehouseScope $scope, ItemUom $uom): void
    {
        abort_unless($item->warehouse_scope === $scope->value && (string) $uom->inventory_item_id === (string) $item->id, 404);

        $uom->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveBarcode(InventoryItem $item, WarehouseScope $scope, array $data): InventoryItemBarcode
    {
        abort_unless($item->warehouse_scope === $scope->value, 404);

        $factor = (float) ($data['conversion_factor'] ?? 1);
        if ($factor <= 0) {
            throw ValidationException::withMessages([
                'conversion_factor' => 'Faktor konversi kemasan barcode harus lebih besar dari 0.',
            ]);
        }

        $barcodeType = BarcodeType::tryFrom(strtoupper(trim((string) ($data['barcode_type'] ?? 'EAN13'))))
            ?? BarcodeType::EAN13;

        /** @var InventoryItemBarcode $barcode */
        $barcode = InventoryItemBarcode::query()->create([
            'inventory_item_id' => $item->id,
            'barcode_value' => trim((string) $data['barcode_value']),
            'barcode_type' => $barcodeType,
            'pack_uom' => strtoupper(trim((string) ($data['pack_uom'] ?? $item->base_uom))),
            'conversion_factor' => $factor,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        return $barcode;
    }

    public function toggleBarcode(InventoryItem $item, WarehouseScope $scope, InventoryItemBarcode $barcode): InventoryItemBarcode
    {
        abort_unless($item->warehouse_scope === $scope->value && (string) $barcode->inventory_item_id === (string) $item->id, 404);

        $barcode->update(['is_active' => ! $barcode->is_active]);

        return $barcode->fresh();
    }

    public function deleteBarcode(InventoryItem $item, WarehouseScope $scope, InventoryItemBarcode $barcode): void
    {
        abort_unless($item->warehouse_scope === $scope->value && (string) $barcode->inventory_item_id === (string) $item->id, 404);

        $barcode->delete();
    }

    /**
     * Lookup SKU berdasarkan scan barcode kemasan dalam scope gudang aktif.
     *
     * @return array{
     *     item_id: string,
     *     sku: string,
     *     name: string,
     *     base_uom: string,
     *     barcode_value: string,
     *     barcode_type: string,
     *     pack_uom: string,
     *     conversion_factor: float
     * }|null
     */
    public function lookupByBarcode(WarehouseScope $scope, string $barcodeValue): ?array
    {
        $trimmed = trim($barcodeValue);
        if ($trimmed === '') {
            return null;
        }

        /** @var InventoryItemBarcode|null $barcode */
        $barcode = InventoryItemBarcode::query()
            ->with('item')
            ->where('barcode_value', $trimmed)
            ->where('is_active', true)
            ->whereHas('item', static fn ($q) => $q
                ->where('warehouse_scope', $scope->value)
                ->where('is_active', true))
            ->first();

        if ($barcode === null || $barcode->item === null) {
            return null;
        }

        return [
            'item_id' => (string) $barcode->item->id,
            'sku' => (string) $barcode->item->sku,
            'name' => (string) $barcode->item->name,
            'base_uom' => (string) $barcode->item->base_uom,
            'barcode_value' => (string) $barcode->barcode_value,
            'barcode_type' => $barcode->barcode_type instanceof BarcodeType
                ? $barcode->barcode_type->value
                : (string) $barcode->barcode_type,
            'pack_uom' => (string) $barcode->pack_uom,
            'conversion_factor' => (float) $barcode->conversion_factor,
        ];
    }
}
