<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicationRequestItem extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'pharmacy.medication_request_items';

    protected $fillable = [
        'tenant_id', 'medication_request_id', 'medication_id', 'compound_name',
        'is_compound', 'qty', 'dosage_form', 'dose', 'route', 'frequency', 'duration',
        'instructions', 'is_high_alert', 'stopped_by', 'stopped_at', 'stop_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_compound' => 'boolean',
            'is_high_alert' => 'boolean',
            'qty' => 'float',
            'stopped_at' => 'datetime',
        ];
    }

    public function isStopped(): bool
    {
        return $this->stopped_at !== null;
    }

    /**
     * @return BelongsTo<Medication, $this>
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'medication_id');
    }

    /**
     * @return HasMany<MedicationRequestIngredient, $this>
     */
    public function ingredients(): HasMany
    {
        return $this->hasMany(MedicationRequestIngredient::class, 'medication_request_item_id');
    }

    /**
     * @return HasMany<PrescriptionReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(PrescriptionReview::class, 'medication_request_item_id');
    }

    /**
     * @return HasMany<PrescriptionClarification, $this>
     */
    public function clarifications(): HasMany
    {
        return $this->hasMany(PrescriptionClarification::class, 'medication_request_item_id');
    }
}
