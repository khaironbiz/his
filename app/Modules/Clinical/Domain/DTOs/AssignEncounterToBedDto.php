<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

final readonly class AssignEncounterToBedDto
{
    public function __construct(
        public string $encounterId,
        public string $bedLocationId,
        public string $actorUserId,
        public ?string $dpjpPractitionerId = null,
        public ?string $sepNumber = null,
        public ?string $reason = null,
    ) {}
}
