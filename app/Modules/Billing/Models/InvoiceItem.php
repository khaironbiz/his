<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Models\BaseTenantModel;

class InvoiceItem extends BaseTenantModel
{
    protected $table = 'billing.invoice_items';

    protected $fillable = ['tenant_id', 'invoice_id', 'charge_item_id', 'qty', 'amount'];
}
