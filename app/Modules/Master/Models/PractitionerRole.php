<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class PractitionerRole extends BaseTenantModel
{
    protected $table = 'master.practitioner_roles';

    protected $fillable = [
        'tenant_id',
        'practitioner_id',
        'organization_id',
        'healthcare_service_id',
        'role_code',
        'specialty_code',
        'specialty_display',
        'location_id',
        'sip_number',
        'sip_valid_until',
        'is_primary',
        'effective_from',
        'effective_to',
        'phone',
        'email',
        'notes',
        'is_active',
        'fhir_id',
        'fhir_payload',
    ];

    protected function casts(): array
    {
        return [
            'role_code' => FhirPractitionerRoleCode::class,
            'sip_valid_until' => 'date',
            'is_primary' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
            'fhir_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Practitioner, $this>
     */
    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class, 'practitioner_id');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<HealthcareService, $this>
     */
    public function healthcareService(): BelongsTo
    {
        return $this->belongsTo(HealthcareService::class, 'healthcare_service_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return HasMany<Schedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'practitioner_role_id');
    }

    /**
     * @param  Builder<PractitionerRole>  $query
     * @return Builder<PractitionerRole>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Returns whether this role assignment is currently active and within its effective period.
     */
    public function isEffectivelyActive(?Carbon $today = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today ??= Carbon::today();

        if ($this->effective_from !== null && $this->effective_from->gt($today)) {
            return false;
        }

        if ($this->effective_to !== null && $this->effective_to->lt($today)) {
            return false;
        }

        return true;
    }
}
