<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class GenerateSlotsDto
{
    public function __construct(
        public string $startDate,
        public string $endDate,
        public ?string $scheduleId = null,
    ) {}
}
