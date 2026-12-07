<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends BaseTenantModel
{
    protected $table = 'procurement.stock_opname_items';

    protected $fillable = [
        'tenant_id',
        'stock_opname_id',
        'inventory_item_id',
        'stock_batch_id',
        'batch_number',
        'expired_date',
        'system_qty',
        'physical_qty',
        'variance_qty',
        'unit_cost',
        'variance_value',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expired_date' => 'date',
            'system_qty' => 'float',
            'physical_qty' => 'float',
            'variance_qty' => 'float',
            'unit_cost' => 'float',
            'variance_value' => 'float',
        ];
    }

    /** @return BelongsTo<StockOpname, $this> */
    public function opname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /** @return BelongsTo<StockBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }
}
