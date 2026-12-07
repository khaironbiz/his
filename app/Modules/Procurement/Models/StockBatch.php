<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBatch extends BaseTenantModel
{
    protected $table = 'procurement.stock_batches';

    protected $fillable = ['tenant_id', 'warehouse_id', 'inventory_item_id', 'batch_number', 'expired_date', 'qty_on_hand', 'unit_cost'];

    protected function casts(): array
    {
        return [
            'expired_date' => 'date',
            'qty_on_hand' => 'float',
            'unit_cost' => 'float',
        ];
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
