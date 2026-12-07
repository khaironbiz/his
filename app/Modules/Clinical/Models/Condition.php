<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Condition extends BaseTenantModel
{
    protected $table = 'clinical.conditions';

    protected $fillable = [
        'tenant_id',
        'encounter_id',
        'patient_id',
        'code',
        'display',
        'type',
        'recorded_by',
    ];

    /**
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }
}
