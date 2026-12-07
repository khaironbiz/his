<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\PharmacyOrderType;
use App\Modules\Procurement\Domain\Enums\PurchaseOrderStatus;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends BaseTenantModel
{
    protected $table = 'procurement.purchase_orders';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'purchase_requisition_id',
        'warehouse_id',
        'po_number',
        'order_type',
        'order_date',
        'expected_delivery_date',
        'status',
        'total_amount',
        'payment_term_days',
        'created_by',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_delivery_date' => 'date',
            'total_amount' => 'float',
            'payment_term_days' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    /** @return BelongsTo<PurchaseRequisition, $this> */
    public function purchaseRequisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }

    /** @return HasMany<GoodsReceipt, $this> */
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class, 'purchase_order_id');
    }

    public function statusLabel(): string
    {
        return PurchaseOrderStatus::tryFrom((string) $this->status)?->label()
            ?? ucfirst((string) $this->status);
    }

    public function orderTypeLabel(): string
    {
        return PharmacyOrderType::tryFrom((string) $this->order_type)?->label()
            ?? 'SP Reguler';
    }
}
