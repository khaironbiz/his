<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class SaveTerminologyConceptDto
{
    /**
     * @param  array<string, mixed>|null  $attributes
     */
    public function __construct(
        public string $codeSystemId,
        public string $code,
        public string $display,
        public ?string $definition = null,
        public ?string $parentCode = null,
        public ?array $attributes = null,
        public bool $isActive = true,
    ) {}
}
