<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\ScheduleSlot;

/**
 * Membangun payload HL7 FHIR R4 Schedule & Slot (zero null fields).
 */
final class FhirScheduleSlotPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function buildSchedule(Schedule $schedule): array
    {
        $schedule->loadMissing(['practitionerRole.practitioner', 'location']);

        $actors = [];
        $prac = $schedule->practitionerRole?->practitioner;
        if ($prac !== null) {
            $actors[] = [
                'reference' => 'Practitioner/'.($prac->ihs_practitioner_id ?: $prac->id),
                'display' => $prac->full_name,
            ];
        }

        if ($schedule->location !== null) {
            $actors[] = [
                'reference' => 'Location/'.($schedule->location->fhir_id ?: $schedule->location->id),
                'display' => $schedule->location->name,
            ];
        }

        $payload = [
            'resourceType' => 'Schedule',
            'id' => $schedule->fhir_id ?: $schedule->id,
            'active' => (bool) $schedule->is_active,
            'serviceCategory' => [
                [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/service-category',
                            'code' => '17',
                            'display' => 'General Practice',
                        ],
                    ],
                ],
            ],
            'actor' => $actors,
        ];

        $commentParts = array_filter([
            $schedule->dayLabel().' '.substr((string) $schedule->start_time, 0, 5).'–'.substr((string) $schedule->end_time, 0, 5),
            "Kuota {$schedule->quota} ({$schedule->slot_duration_minutes} mnt/slot)",
            $schedule->comment,
        ]);

        if ($commentParts !== []) {
            $payload['comment'] = implode(' • ', $commentParts);
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildSlot(ScheduleSlot $slot): array
    {
        $slot->loadMissing('schedule');

        $scheduleRef = $slot->schedule?->fhir_id ?: $slot->schedule_id;

        $payload = [
            'resourceType' => 'Slot',
            'id' => $slot->fhir_id ?: $slot->id,
            'schedule' => [
                'reference' => 'Schedule/'.$scheduleRef,
            ],
            'status' => $slot->fhirStatus(),
            'start' => $slot->start_at->toIso8601String(),
            'end' => $slot->end_at->toIso8601String(),
        ];

        if ($slot->block_reason !== null && trim($slot->block_reason) !== '') {
            $payload['comment'] = trim($slot->block_reason);
        }

        return $payload;
    }
}
