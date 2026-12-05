<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Modules\Patient\Models\Patient;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Encounter extends BaseTenantModel
{
    protected $table = 'clinical.encounters';

    protected $fillable = [
        'tenant_id',
        'patient_id',
        'encounter_number',
        'class',
        'status',
        'dpjp_practitioner_id',
        'location_id',
        'admitted_at',
        'discharged_at',
    ];

    protected function casts(): array
    {
        return [
            'admitted_at' => 'datetime',
            'discharged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /**
     * @return HasMany<Observation, $this>
     */
    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class, 'encounter_id')->latest('effective_at');
    }

    /**
     * @return HasMany<ClinicalNote, $this>
     */
    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class, 'encounter_id')->latest();
    }
}
