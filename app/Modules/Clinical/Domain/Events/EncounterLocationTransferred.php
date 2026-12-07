<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Events;

final readonly class EncounterLocationTransferred
{
    public function __construct(
        public string $tenantId,
        public string $encounterId,
        public ?string $previousLocationId,
        public string $newLocationId,
        public string $encounterClass,
        public ?string $actorUserId = null,
    ) {}
}
