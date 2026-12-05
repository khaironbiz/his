<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Shared\Models\BaseTenantModel;

class CostCenter extends BaseTenantModel
{
    protected $table = 'accounting.cost_centers';

    protected $fillable = ['tenant_id', 'code', 'name', 'organization_id'];
}
