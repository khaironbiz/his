<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Modules\Master\Models\Practitioner;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EncounterParticipant extends BaseTenantModel
{
    protected $table = 'clinical.encounter_participants';

    protected $fillable = [
        'tenant_id',
        'encounter_id',
        'practitioner_id',
        'role',
    ];

    /**
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<Practitioner, $this>
     */
    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class, 'practitioner_id');
    }
}
