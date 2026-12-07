<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;

final readonly class TransitionEncounterStatusDto
{
    public function __construct(
        public FhirEncounterStatus $targetStatus,
        public string $actorUserId,
        public ?string $dischargeDisposition = null,
        public ?string $cancelReason = null,
    ) {}
}
