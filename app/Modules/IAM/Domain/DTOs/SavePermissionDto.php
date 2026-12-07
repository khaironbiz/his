<?php

declare(strict_types=1);

namespace App\Modules\IAM\Domain\DTOs;

final readonly class SavePermissionDto
{
    public function __construct(
        public string $name,
        public string $module,
        public ?string $description = null,
    ) {}
}
