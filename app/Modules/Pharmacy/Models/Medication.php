<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;

class Medication extends BaseTenantModel
{
    protected $table = 'pharmacy.medications';

    protected $fillable = [
        'tenant_id', 'inventory_item_id', 'name', 'substance_code',
        'kfa_code', 'snomed_code', 'atc_code', 'dosage_form',
        'is_high_alert', 'is_lasa', 'is_narcotic', 'is_psychotropic',
    ];

    protected function casts(): array
    {
        return [
            'is_high_alert' => 'boolean',
            'is_lasa' => 'boolean',
            'is_narcotic' => 'boolean',
            'is_psychotropic' => 'boolean',
        ];
    }
}
