<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Modules\Clinical\Domain\Enums\FhirAppointmentStatus;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\ScheduleSlot;
use App\Modules\Patient\Models\Patient;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'clinical.appointments';

    protected $fillable = [
        'tenant_id',
        'patient_id',
        'schedule_slot_id',
        'practitioner_id',
        'location_id',
        'payer_id',
        'queue_number',
        'status',
        'reason_text',
        'cancel_reason',
        'booked_by',
        'scheduled_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => FhirAppointmentStatus::class,
            'scheduled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /**
     * @return BelongsTo<ScheduleSlot, $this>
     */
    public function scheduleSlot(): BelongsTo
    {
        return $this->belongsTo(ScheduleSlot::class, 'schedule_slot_id');
    }

    /**
     * @return BelongsTo<Practitioner, $this>
     */
    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(Practitioner::class, 'practitioner_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return BelongsTo<Payer, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class, 'payer_id');
    }

    /**
     * @return HasOne<Encounter, $this>
     */
    public function encounter(): HasOne
    {
        return $this->hasOne(Encounter::class, 'appointment_id');
    }
}
