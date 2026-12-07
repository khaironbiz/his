<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class SaveProfessionDto
{
    public function __construct(
        public string $code,
        public string $name,
        public bool $isClinical = true,
        public bool $isActive = true,
        public ?string $fhirCode = null,
        public ?string $description = null,
    ) {}
}
