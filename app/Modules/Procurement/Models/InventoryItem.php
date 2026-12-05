<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;

class InventoryItem extends BaseTenantModel
{
    protected $table = 'procurement.inventory_items';

    protected $fillable = ['tenant_id', 'item_category_id', 'sku', 'name', 'base_uom', 'min_stock', 'reorder_point', 'avg_cost', 'is_active'];
}
