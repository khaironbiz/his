<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Events;

final readonly class AppointmentCancelled
{
    public function __construct(
        public string $tenantId,
        public string $appointmentId,
        public ?string $scheduleSlotId,
        public ?string $actorUserId = null,
    ) {}
}
