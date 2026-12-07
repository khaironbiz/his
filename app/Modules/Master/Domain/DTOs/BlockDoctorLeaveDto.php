<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class BlockDoctorLeaveDto
{
    public function __construct(
        public string $practitionerId,
        public string $startDate,
        public string $endDate,
        public string $reason,
        public ?string $scheduleId = null,
    ) {}
}
