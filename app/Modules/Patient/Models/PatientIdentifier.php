<?php

declare(strict_types=1);

namespace App\Modules\Patient\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientIdentifier extends BaseTenantModel
{
    protected $table = 'clinical.patient_identifiers';

    protected $fillable = ['tenant_id', 'patient_id', 'system', 'value'];

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}
