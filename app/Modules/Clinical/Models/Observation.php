<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Observation extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'clinical.observations';

    protected $fillable = [
        'tenant_id',
        'encounter_id',
        'patient_id',
        'loinc_code',
        'display_name',
        'value_numeric',
        'value_string',
        'unit',
        'interpretation',
        'recorded_by',
        'effective_at',
    ];

    protected function casts(): array
    {
        return [
            'value_numeric' => 'float',
            'effective_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }
}
