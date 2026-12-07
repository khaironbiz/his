<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Modules\Clinical\Domain\Enums\EncounterCareStage;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Patient\Models\Patient;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Encounter extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'clinical.encounters';

    protected $fillable = [
        'tenant_id',
        'patient_id',
        'appointment_id',
        'encounter_number',
        'class',
        'status',
        'priority_code',
        'care_stage',
        'admission_source',
        'discharge_disposition',
        'reason_text',
        'queue_number',
        'status_history',
        'cancel_reason',
        'dpjp_practitioner_id',
        'location_id',
        'service_provider_id',
        'payer_id',
        'sep_number',
        'registered_by',
        'fhir_id',
        'fhir_payload',
        'admitted_at',
        'discharged_at',
    ];

    protected function casts(): array
    {
        return [
            'class' => FhirEncounterClass::class,
            'status' => FhirEncounterStatus::class,
            'priority_code' => FhirEncounterPriority::class,
            'care_stage' => EncounterCareStage::class,
            'status_history' => 'array',
            'fhir_payload' => 'array',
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
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'appointment_id');
    }

    /**
     * @return BelongsTo<Practitioner, $this>
     */
    public function dpjp(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class, 'dpjp_practitioner_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function serviceProvider(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'service_provider_id');
    }

    /**
     * @return BelongsTo<Payer, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class, 'payer_id');
    }

    /**
     * @return HasMany<EncounterParticipant, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(EncounterParticipant::class, 'encounter_id');
    }

    /**
     * @return HasMany<EncounterLocation, $this>
     */
    public function encounterLocations(): HasMany
    {
        return $this->hasMany(EncounterLocation::class, 'encounter_id')->orderBy('started_at');
    }

    /**
     * @return HasMany<Condition, $this>
     */
    public function conditions(): HasMany
    {
        return $this->hasMany(Condition::class, 'encounter_id');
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
