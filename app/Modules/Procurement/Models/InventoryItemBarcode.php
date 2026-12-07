<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryItemBarcode extends BaseTenantModel
{
    protected $table = 'procurement.inventory_item_barcodes';

    protected $fillable = [
        'tenant_id',
        'inventory_item_id',
        'barcode_value',
        'barcode_type',
        'pack_uom',
        'conversion_factor',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'barcode_type' => BarcodeType::class,
            'conversion_factor' => 'float',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function barcodeTypeLabel(): string
    {
        if ($this->barcode_type instanceof BarcodeType) {
            return $this->barcode_type->label();
        }

        return BarcodeType::tryFrom((string) $this->barcode_type)?->label()
            ?? strtoupper((string) $this->barcode_type);
    }
}
