<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemUom extends BaseTenantModel
{
    protected $table = 'procurement.item_uoms';

    protected $fillable = [
        'tenant_id',
        'inventory_item_id',
        'uom_name',
        'conversion_factor',
        'is_purchase_uom',
        'is_dispense_uom',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'float',
            'is_purchase_uom' => 'boolean',
            'is_dispense_uom' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
