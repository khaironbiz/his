<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Events;

final readonly class PractitionerRoleUpdated
{
    public function __construct(
        public string $practitionerRoleId,
        public string $practitionerId,
        public string $tenantId,
    ) {}
}
