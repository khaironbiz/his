<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;

class MedicationDispenseItem extends BaseTenantModel
{
    protected $table = 'pharmacy.medication_dispense_items';

    protected $fillable = [
        'tenant_id', 'medication_dispense_id', 'medication_request_item_id',
        'stock_batch_id', 'qty', 'unit_cost',
    ];
}
