<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\PurchaseRequisitionStatus;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequisition extends BaseTenantModel
{
    protected $table = 'procurement.purchase_requisitions';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'warehouse_id',
        'pr_number',
        'supply_scope',
        'status',
        'priority',
        'needed_by_date',
        'requested_by',
        'approved_by',
        'approved_at',
        'rejected_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'needed_by_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** @return HasMany<PurchaseRequisitionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionItem::class, 'purchase_requisition_id');
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'purchase_requisition_id');
    }

    public function statusLabel(): string
    {
        return PurchaseRequisitionStatus::tryFrom((string) $this->status)?->label()
            ?? ucfirst((string) $this->status);
    }
}
