<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Modules\Master\Models\Location;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EncounterLocation extends BaseTenantModel
{
    protected $table = 'clinical.encounter_locations';

    protected $fillable = [
        'tenant_id',
        'encounter_id',
        'location_id',
        'status',
        'started_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
}
