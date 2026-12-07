<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Events;

final readonly class EncounterCancelled
{
    public function __construct(
        public string $tenantId,
        public string $encounterId,
        public ?string $locationId,
        public string $encounterClass,
        public bool $wasOccupied,
        public ?string $actorUserId = null,
    ) {}
}
