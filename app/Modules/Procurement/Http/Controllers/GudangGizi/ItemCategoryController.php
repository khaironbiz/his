<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangGizi;

use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Modules\Procurement\Http\Controllers\AbstractScopedItemCategoryController;

class ItemCategoryController extends AbstractScopedItemCategoryController
{
    protected function warehouseScope(): WarehouseScope
    {
        return WarehouseScope::NUTRITION;
    }

    protected function routePrefix(): string
    {
        return 'gudang_gizi.procurement.categories';
    }
}
