<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Shared\Models\BaseTenantModel;

class FiscalPeriod extends BaseTenantModel
{
    protected $table = 'accounting.fiscal_periods';

    protected $fillable = ['tenant_id', 'name', 'start_date', 'end_date', 'status'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }
}
