<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

final readonly class RecordObservationDto
{
    public function __construct(
        public string $encounterId,
        public string $patientId,
        public string $loincCode,
        public string $displayName,
        public ?float $valueNumeric,
        public ?string $valueString,
        public ?string $unit,
        public string $recordedBy,
    ) {}
}
