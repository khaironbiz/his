<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HealthcareService extends BaseTenantModel
{
    protected $table = 'master.healthcare_services';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'code',
        'name',
        'category',
        'fhir_id',
        'service_type_code',
        'service_type_display',
        'specialty_code',
        'specialty_display',
        'comment',
        'extra_details',
        'phone',
        'email',
        'appointment_required',
        'available_times',
        'fhir_payload',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'category' => FhirHealthcareServiceCategory::class,
            'appointment_required' => 'boolean',
            'available_times' => 'array',
            'fhir_payload' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsToMany<Location, $this>
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(
            Location::class,
            SchemaTable::name('master.healthcare_service_locations'),
            'healthcare_service_id',
            'location_id',
        )->withTimestamps();
    }

    /**
     * @return HasMany<PractitionerRole, $this>
     */
    public function practitionerRoles(): HasMany
    {
        return $this->hasMany(PractitionerRole::class, 'healthcare_service_id');
    }
}
