<?php

declare(strict_types=1);

namespace App\Modules\Master\Listeners;

use App\Modules\Clinical\Domain\Events\AppointmentBooked;
use App\Modules\Clinical\Domain\Events\AppointmentCancelled;
use App\Modules\Master\Models\ScheduleSlot;
use App\Modules\Master\Services\FhirScheduleSlotPayloadBuilder;

final class SyncScheduleSlotOnAppointmentEvents
{
    public function __construct(
        private readonly FhirScheduleSlotPayloadBuilder $fhirBuilder,
    ) {}

    public function handleBooked(AppointmentBooked $event): void
    {
        /** @var ScheduleSlot|null $slot */
        $slot = ScheduleSlot::query()->find($event->scheduleSlotId);
        if ($slot === null) {
            return;
        }

        $slot->forceFill(['status' => 'busy'])->save();
        $slot->forceFill(['fhir_payload' => $this->fhirBuilder->buildSlot($slot)])->save();
    }

    public function handleCancelled(AppointmentCancelled $event): void
    {
        if ($event->scheduleSlotId === null) {
            return;
        }

        /** @var ScheduleSlot|null $slot */
        $slot = ScheduleSlot::query()->find($event->scheduleSlotId);
        if ($slot === null) {
            return;
        }

        $slot->forceFill(['status' => 'free', 'block_reason' => null])->save();
        $slot->forceFill(['fhir_payload' => $this->fhirBuilder->buildSlot($slot)])->save();
    }
}
