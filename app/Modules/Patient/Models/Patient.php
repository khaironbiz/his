<?php

declare(strict_types=1);

namespace App\Modules\Patient\Models;

use App\Modules\Clinical\Models\AllergyIntolerance;
use App\Modules\Clinical\Models\Encounter;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'clinical.patients';

    protected $fillable = [
        'tenant_id', 'user_id', 'mrn', 'full_name', 'mother_name', 'gender',
        'birth_place', 'birth_date', 'religion_code', 'marital_status_code',
        'education_code', 'occupation_code', 'ethnicity', 'language_code',
        'citizenship', 'country_code',
        'nik_encrypted', 'nik_hash', 'mother_nik_encrypted', 'mother_nik_hash',
        'ihs_patient_id', 'fhir_payload',
        'ktp_address_line', 'ktp_rt', 'ktp_rw', 'ktp_village_code',
        'ktp_district_code', 'ktp_city_code', 'ktp_province_code', 'ktp_postal_code',
        'domicile_same_as_ktp', 'domicile_address_line', 'domicile_rt', 'domicile_rw',
        'domicile_village_code', 'domicile_district_code', 'domicile_city_code',
        'domicile_province_code', 'domicile_postal_code',
        'mobile_phone', 'home_phone', 'email',
        'is_newborn', 'multiple_birth_order', 'is_unknown_identity', 'is_deceased', 'deceased_at',
    ];

    protected $hidden = [
        'nik_encrypted',
        'nik_hash',
        'mother_nik_encrypted',
        'mother_nik_hash',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'fhir_payload' => 'array',
            'domicile_same_as_ktp' => 'boolean',
            'is_newborn' => 'boolean',
            'multiple_birth_order' => 'integer',
            'is_unknown_identity' => 'boolean',
            'is_deceased' => 'boolean',
            'deceased_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Encounter, $this>
     */
    public function encounters(): HasMany
    {
        return $this->hasMany(Encounter::class, 'patient_id');
    }

    /**
     * @return HasMany<AllergyIntolerance, $this>
     */
    public function allergies(): HasMany
    {
        return $this->hasMany(AllergyIntolerance::class, 'patient_id');
    }

    /**
     * @return HasMany<PatientIdentifier, $this>
     */
    public function identifiers(): HasMany
    {
        return $this->hasMany(PatientIdentifier::class, 'patient_id');
    }

    /**
     * @return HasMany<PatientContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(PatientContact::class, 'patient_id');
    }
}
