<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;

class PrescriptionReview extends BaseTenantModel
{
    protected $table = 'pharmacy.prescription_reviews';

    protected $fillable = [
        'tenant_id', 'medication_request_item_id', 'reviewer_id',
        'admin_ok', 'pharmaceutical_ok', 'clinical_ok', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'admin_ok' => 'boolean',
            'pharmaceutical_ok' => 'boolean',
            'clinical_ok' => 'boolean',
        ];
    }
}
