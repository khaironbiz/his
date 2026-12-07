<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends BaseTenantModel
{
    protected $table = 'procurement.purchase_order_items';

    protected $fillable = [
        'tenant_id',
        'purchase_order_id',
        'inventory_item_id',
        'qty',
        'qty_received',
        'unit_price',
        'discount',
        'tax_ppn',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'qty_received' => 'float',
            'unit_price' => 'float',
            'discount' => 'float',
            'tax_ppn' => 'float',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function remainingQty(): float
    {
        return max(0.0, (float) $this->qty - (float) $this->qty_received);
    }
}
