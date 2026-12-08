<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain\DTOs;

use App\Modules\Billing\Domain\Enums\InpatientCareClass;

final readonly class SaveInpatientTariffDto
{
    public function __construct(
        public string $code,
        public string $name,
        public InpatientCareClass $careClass,
        public float $amount,
        public ?string $effectiveFrom = null,
        public ?string $effectiveTo = null,
        public bool $isActive = true,
    ) {}
}
