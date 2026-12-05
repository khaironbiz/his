<?php

declare(strict_types=1);

namespace App\Modules\Patient\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientContact extends BaseTenantModel
{
    protected $table = 'clinical.patient_contacts';

    protected $fillable = ['tenant_id', 'patient_id', 'relationship', 'name', 'phone'];

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}
