<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\PayerType;

final readonly class SavePayerDto
{
    public function __construct(
        public string $code,
        public string $name,
        public PayerType $type,
        public bool $isActive = true,
    ) {}
}
