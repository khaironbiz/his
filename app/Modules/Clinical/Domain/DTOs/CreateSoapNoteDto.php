<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

final readonly class CreateSoapNoteDto
{
    public function __construct(
        public string $encounterId,
        public string $authorId,
        public ?string $subjective,
        public ?string $objective,
        public ?string $assessment,
        public ?string $plan,
        public bool $verifyAsDpjp = false,
    ) {}
}
