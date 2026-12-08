<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Events;

final readonly class PractitionerUpdated
{
    public function __construct(
        public string $practitionerId,
        public string $tenantId,
    ) {}
}
