<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\IAM\Models\User;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockOpname extends BaseTenantModel
{
    protected $table = 'procurement.stock_opnames';

    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'opname_number',
        'ba_number',
        'ba_title',
        'opname_date',
        'status',
        'conducted_by',
        'witness_1_name',
        'witness_2_name',
        'supervisor_name',
        'finalized_by',
        'finalized_at',
        'adjustment_notes',
    ];

    protected function casts(): array
    {
        return [
            'opname_date' => 'date',
            'finalized_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    /** @return BelongsTo<User, $this> */
    public function conductor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /** @return HasMany<StockOpnameItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class, 'stock_opname_id');
    }

    public function isFinalized(): bool
    {
        return $this->status === 'finalized';
    }
}
