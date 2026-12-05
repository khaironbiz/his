<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Shared\Models\BaseTenantModel;

class Warehouse extends BaseTenantModel
{
    protected $table = 'procurement.warehouses';

    protected $fillable = ['tenant_id', 'code', 'name', 'type', 'is_active'];
}
