<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Events;

final readonly class EncounterLocationAssigned
{
    public function __construct(
        public string $tenantId,
        public string $encounterId,
        public string $locationId,
        public string $encounterClass,
        public ?string $actorUserId = null,
    ) {}
}
