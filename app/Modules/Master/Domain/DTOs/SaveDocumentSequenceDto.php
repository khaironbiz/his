<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

final readonly class SaveDocumentSequenceDto
{
    public function __construct(
        public string $docType,
        public int $year,
        public int $month,
        public string $prefix = '',
        public int $lastNumber = 0,
        public bool $forceCounterOverride = false,
    ) {}
}
