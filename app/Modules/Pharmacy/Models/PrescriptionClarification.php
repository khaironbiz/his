<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;

class PrescriptionClarification extends BaseTenantModel
{
    protected $table = 'pharmacy.prescription_clarifications';

    protected $fillable = [
        'tenant_id', 'medication_request_item_id', 'pharmacist_id', 'doctor_id',
        'proposed_change', 'status', 'doctor_response', 'responded_at',
    ];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }
}
