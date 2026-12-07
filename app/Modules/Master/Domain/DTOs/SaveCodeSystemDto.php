<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class SaveCodeSystemDto
{
    public function __construct(
        public string $code,
        public string $uri,
        public string $name,
        public ?string $description = null,
    ) {}
}
