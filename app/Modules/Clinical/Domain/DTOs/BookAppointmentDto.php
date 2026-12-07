<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

final readonly class BookAppointmentDto
{
    public function __construct(
        public string $patientId,
        public string $scheduleSlotId,
        public string $bookedByUserId,
        public ?string $payerId = null,
        public ?string $reasonText = null,
    ) {}
}
