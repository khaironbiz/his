<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;

class AllergyIntolerance extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'clinical.allergy_intolerances';

    protected $fillable = [
        'tenant_id',
        'patient_id',
        'substance_code',
        'substance_name',
        'category',
        'criticality',
        'reaction',
        'clinical_status',
        'recorded_by',
    ];
}
