<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends BaseTenantModel
{
    protected $table = 'procurement.goods_receipt_items';

    protected $fillable = [
        'tenant_id',
        'goods_receipt_id',
        'inventory_item_id',
        'batch_number',
        'expired_date',
        'qty_received',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'expired_date' => 'date',
            'qty_received' => 'float',
            'unit_cost' => 'float',
        ];
    }

    /** @return BelongsTo<GoodsReceipt, $this> */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
