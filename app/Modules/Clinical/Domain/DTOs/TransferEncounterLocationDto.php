<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

final readonly class TransferEncounterLocationDto
{
    public function __construct(
        public string $newLocationId,
        public string $actorUserId,
        public ?string $reason = null,
    ) {}
}
