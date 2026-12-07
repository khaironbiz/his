<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Modules\Clinical\Models\Encounter;
use App\Modules\IAM\Models\User;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicationRequest extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'pharmacy.medication_requests';

    protected $fillable = [
        'tenant_id', 'encounter_id', 'prescriber_id', 'prescription_number', 'status', 'priority', 'category',
    ];

    /**
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function prescriber(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescriber_id');
    }

    /**
     * @return HasMany<MedicationRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MedicationRequestItem::class, 'medication_request_id');
    }

    /**
     * @return HasMany<MedicationDispense, $this>
     */
    public function dispenses(): HasMany
    {
        return $this->hasMany(MedicationDispense::class, 'medication_request_id');
    }
}
