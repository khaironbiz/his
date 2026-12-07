<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Schedule extends BaseTenantModel
{
    protected $table = 'master.schedules';

    protected $fillable = [
        'tenant_id',
        'practitioner_role_id',
        'location_id',
        'day_of_week',
        'start_time',
        'end_time',
        'quota',
        'slot_duration_minutes',
        'is_active',
        'comment',
        'fhir_id',
        'fhir_payload',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'quota' => 'integer',
            'slot_duration_minutes' => 'integer',
            'is_active' => 'boolean',
            'fhir_payload' => 'array',
        ];
    }

    public function dayLabel(): string
    {
        return match ($this->day_of_week) {
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
            default => 'Hari '.$this->day_of_week,
        };
    }

    /**
     * @return BelongsTo<PractitionerRole, $this>
     */
    public function practitionerRole(): BelongsTo
    {
        return $this->belongsTo(PractitionerRole::class, 'practitioner_role_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * @return HasMany<ScheduleSlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(ScheduleSlot::class, 'schedule_id');
    }
}
