<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Models\BaseTenantModel;

class Payment extends BaseTenantModel
{
    protected $table = 'billing.payments';

    protected $fillable = ['tenant_id', 'cashier_shift_id', 'payment_method', 'amount', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'paid_at' => 'datetime'];
    }
}
