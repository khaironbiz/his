<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Models\BaseTenantModel;

class ChargeItem extends BaseTenantModel
{
    protected $table = 'billing.charge_items';

    protected $fillable = [
        'tenant_id', 'encounter_id', 'tariff_id', 'source_module', 'source_id',
        'description', 'qty', 'unit_price', 'total_amount', 'is_billed',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'float',
            'unit_price' => 'float',
            'total_amount' => 'float',
            'is_billed' => 'boolean',
        ];
    }
}
