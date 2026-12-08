<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends BaseTenantModel
{
    protected $table = 'master.locations';

    protected $fillable = [
        'tenant_id', 'parent_id', 'organization_id', 'code', 'name', 'description',
        'physical_type', 'mode', 'fhir_status', 'operational_status', 'status',
        'fhir_id', 'longitude', 'latitude', 'altitude', 'phone', 'email', 'fhir_payload',
    ];

    protected function casts(): array
    {
        return [
            'physical_type' => FhirLocationPhysicalType::class,
            'operational_status' => FhirLocationOperationalStatus::class,
            'fhir_payload' => 'array',
            'longitude' => 'float',
            'latitude' => 'float',
            'altitude' => 'float',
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
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsToMany<HealthcareService, $this>
     */
    public function healthcareServices(): BelongsToMany
    {
        return $this->belongsToMany(
            HealthcareService::class,
            SchemaTable::name('master.healthcare_service_locations'),
            'location_id',
            'healthcare_service_id',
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
        return $this->hasMany(HealthcareServiceLocation::class, 'location_id')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order');
    }
}
