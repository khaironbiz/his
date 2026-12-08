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
        'queue_prefix',
        'bpjs_poli_code',
        'bpjs_subspesialis_code',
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
        'not_available',
        'availability_exceptions',
        'fhir_payload',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'category' => FhirHealthcareServiceCategory::class,
            'appointment_required' => 'boolean',
            'available_times' => 'array',
            'not_available' => 'array',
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
        )
            ->withPivot([
                'id',
                'location_role',
                'is_primary',
                'is_active',
                'sort_order',
                'effective_from',
                'effective_to',
                'notes',
            ])
            ->withTimestamps();
    }

    /**
     * @return HasMany<HealthcareServiceLocation, $this>
     */
    public function serviceLocations(): HasMany
    {
        return $this->hasMany(HealthcareServiceLocation::class, 'healthcare_service_id')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    /**
     * @return HasMany<HealthcareServiceLocation, $this>
     */
    public function activeServiceLocations(): HasMany
    {
        return $this->serviceLocations()->currentlyEffective();
    }

    /**
     * @return HasMany<PractitionerRole, $this>
     */
    public function practitionerRoles(): HasMany
    {
        return $this->hasMany(PractitionerRole::class, 'healthcare_service_id');
    }
}
