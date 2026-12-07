<?php

declare(strict_types=1);

namespace App\Modules\IAM\Domain\DTOs;

final readonly class UpdateUserDto
{
    public function __construct(
        public string $name,
        public string $email,
        public string $username,
    ) {}
}
