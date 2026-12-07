<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthcareServiceLocation extends BaseTenantModel
{
    protected $table = 'master.healthcare_service_locations';

    protected $fillable = [
        'tenant_id',
        'healthcare_service_id',
        'location_id',
    ];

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
}
