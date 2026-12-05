<?php

declare(strict_types=1);

namespace App\Modules\IAM\Domain\DTOs;

final readonly class LoginDto
{
    public function __construct(
        public string $username,
        public string $pin,
        public string $otp,
        public ?string $ipAddress = null,
    ) {}
}
