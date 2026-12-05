<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Models;

use App\Shared\Models\BaseTenantModel;

class ChartOfAccount extends BaseTenantModel
{
    protected $table = 'accounting.chart_of_accounts';

    protected $fillable = ['tenant_id', 'account_code', 'account_name', 'account_type', 'normal_balance', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
