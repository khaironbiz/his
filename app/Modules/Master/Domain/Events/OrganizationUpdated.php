<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Events;

final readonly class OrganizationUpdated
{
    public function __construct(
        public string $organizationId,
    ) {}
}
