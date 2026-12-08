<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\HealthcareServiceLocationRole;

final readonly class SaveHealthcareServiceLocationDto
{
    public function __construct(
        public string $locationId,
        public HealthcareServiceLocationRole $locationRole = HealthcareServiceLocationRole::PRIMARY_SERVICE,
        public bool $isPrimary = false,
        public bool $isActive = true,
        public int $sortOrder = 0,
        public ?string $effectiveFrom = null,
        public ?string $effectiveTo = null,
        public ?string $notes = null,
    ) {}
}
