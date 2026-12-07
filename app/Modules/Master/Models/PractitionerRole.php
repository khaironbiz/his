<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PractitionerRole extends BaseTenantModel
{
    protected $table = 'master.practitioner_roles';

    protected $fillable = [
        'tenant_id',
        'practitioner_id',
        'organization_id',
        'healthcare_service_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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
     * @return HasMany<Schedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class, 'practitioner_role_id');
    }
}
