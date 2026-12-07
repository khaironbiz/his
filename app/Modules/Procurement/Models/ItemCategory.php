<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemCategory extends BaseTenantModel
{
    protected $table = 'procurement.item_categories';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'warehouse_scope',
        'sku_prefix',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<InventoryItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryItem::class, 'item_category_id');
    }

    public function scopeLabel(): string
    {
        return WarehouseScope::tryFrom((string) $this->warehouse_scope)?->label()
            ?? ucfirst((string) $this->warehouse_scope);
    }
}
