<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangFarmasi;

use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Modules\Procurement\Http\Controllers\AbstractScopedSkuController;

class SkuController extends AbstractScopedSkuController
{
    protected function warehouseScope(): WarehouseScope
    {
        return WarehouseScope::PHARMACY;
    }

    protected function routePrefix(): string
    {
        return 'gudang_farmasi.procurement.skus';
    }

    protected function categoryRoutePrefix(): string
    {
        return 'gudang_farmasi.procurement.categories';
    }
}
