<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequisitionItem extends BaseTenantModel
{
    protected $table = 'procurement.purchase_requisition_items';

    protected $fillable = [
        'tenant_id',
        'purchase_requisition_id',
        'inventory_item_id',
        'preferred_vendor_id',
        'qty_requested',
        'qty_approved',
        'uom',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_requested' => 'float',
            'qty_approved' => 'float',
        ];
    }

    /** @return BelongsTo<PurchaseRequisition, $this> */
    public function purchaseRequisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function preferredVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'preferred_vendor_id');
    }
}
