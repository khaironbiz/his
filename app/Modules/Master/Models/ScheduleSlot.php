<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleSlot extends BaseTenantModel
{
    protected $table = 'master.schedule_slots';

    protected $fillable = [
        'tenant_id',
        'schedule_id',
        'start_at',
        'end_at',
        'status',
        'block_reason',
        'fhir_id',
        'fhir_payload',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'fhir_payload' => 'array',
        ];
    }

    public function fhirStatus(): string
    {
        return match ($this->status) {
            'free' => 'free',
            'busy' => 'busy',
            default => 'busy-unavailable',
        };
    }

    /**
     * @return BelongsTo<Schedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'schedule_id');
    }
}
