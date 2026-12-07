<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class SaveScheduleDto
{
    public function __construct(
        public string $practitionerId,
        public string $locationId,
        public int $dayOfWeek,
        public string $startTime,
        public string $endTime,
        public int $quota = 20,
        public int $slotDurationMinutes = 15,
        public bool $isActive = true,
        public ?string $comment = null,
        public ?string $fhirId = null,
    ) {}
}
