<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Events;

final readonly class HealthcareServiceUpdated
{
    public function __construct(
        public string $healthcareServiceId,
        public string $tenantId,
    ) {}
}
