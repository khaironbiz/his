<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends BaseTenantModel
{
    protected $table = 'master.organizations';

    protected $fillable = [
        'tenant_id', 'parent_id', 'code', 'type_code', 'name', 'alias',
        'fhir_id', 'phone', 'email', 'website', 'address_line',
        'province_code', 'city_code', 'district_code', 'village_code',
        'postal_code', 'fhir_payload', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'fhir_payload' => 'array',
            'type_code' => FhirOrganizationType::class,
        ];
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
     * @return HasMany<HealthcareService, $this>
     */
    public function healthcareServices(): HasMany
    {
        return $this->hasMany(HealthcareService::class, 'organization_id');
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class, 'organization_id');
    }

    /**
     * @return HasMany<PractitionerRole, $this>
     */
    public function practitionerRoles(): HasMany
    {
        return $this->hasMany(PractitionerRole::class, 'organization_id');
    }

    /**
     * @return HasMany<OrganizationManager, $this>
     */
    public function managers(): HasMany
    {
        return $this->hasMany(OrganizationManager::class, 'organization_id');
    }

    /**
     * @return HasMany<OrganizationManager, $this>
     */
    public function activeManagers(): HasMany
    {
        return $this->hasMany(OrganizationManager::class, 'organization_id')
            ->currentlyEffective()
            ->orderByDesc('is_primary')
            ->orderBy('created_at');
    }
}
