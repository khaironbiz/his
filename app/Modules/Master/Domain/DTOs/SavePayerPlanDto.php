<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class SavePayerPlanDto
{
    /**
     * @param  array<string, mixed>|null  $coverageRules
     */
    public function __construct(
        public string $className,
        public ?array $coverageRules = null,
        public bool $isActive = true,
    ) {}
}
