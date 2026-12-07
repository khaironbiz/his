<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Enums\StorageCondition;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryItem extends BaseTenantModel
{
    protected $table = 'procurement.inventory_items';

    protected $fillable = [
        'tenant_id',
        'item_category_id',
        'manufacturer_id',
        'supply_type',
        'warehouse_scope',
        'sku',
        'kfa_code',
        'name',
        'base_uom',
        'storage_condition',
        'description',
        'min_stock',
        'reorder_point',
        'avg_cost',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_stock' => 'float',
            'reorder_point' => 'float',
            'avg_cost' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<ItemCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    /** @return BelongsTo<Manufacturer, $this> */
    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

    /** @return HasMany<ItemUom, $this> */
    public function uoms(): HasMany
    {
        return $this->hasMany(ItemUom::class, 'inventory_item_id')
            ->orderBy('conversion_factor')
            ->orderBy('uom_name');
    }

    /** @return HasMany<InventoryItemBarcode, $this> */
    public function barcodes(): HasMany
    {
        return $this->hasMany(InventoryItemBarcode::class, 'inventory_item_id')
            ->orderBy('conversion_factor')
            ->orderBy('barcode_value');
    }

    /** @return HasMany<StockBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class, 'inventory_item_id')
            ->orderBy('expired_date')
            ->orderBy('created_at');
    }

    /**
     * Memeriksa apakah SKU sudah pernah dipakai pada transaksi (PO, GRN, Batch, atau Mutasi Stok).
     * Bila true, kode SKU dan `base_uom` dikunci (read-only) untuk menjaga integritas audit & HPP.
     */
    public function hasTransactionHistory(): bool
    {
        return StockBatch::query()->where('inventory_item_id', $this->id)->exists()
            || StockMovement::query()->where('inventory_item_id', $this->id)->exists()
            || PurchaseOrderItem::query()->where('inventory_item_id', $this->id)->exists()
            || GoodsReceiptItem::query()->where('inventory_item_id', $this->id)->exists();
    }

    public function supplyTypeLabel(): string
    {
        return PharmacySupplyType::tryFrom((string) $this->supply_type)?->label()
            ?? match ((string) $this->supply_type) {
                'umum' => 'Logistik Umum',
                'gizi' => 'Bahan Makanan / Gizi',
                default => ucfirst(str_replace('_', ' ', (string) $this->supply_type)),
            };
    }

    public function storageConditionLabel(): string
    {
        return StorageCondition::tryFrom((string) $this->storage_condition)?->label()
            ?? 'Suhu Ruang (Ambient)';
    }
}
