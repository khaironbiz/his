<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\PractitionerEmploymentType;

final readonly class SavePractitionerDto
{
    public function __construct(
        public string $professionId,
        public string $fullName,
        public ?string $userId = null,
        public ?string $prefixTitle = null,
        public ?string $suffixTitle = null,
        public ?string $nik = null,
        public bool $clearNik = false,
        public ?string $gender = null,
        public ?string $birthDate = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $strNumber = null,
        public ?string $strIssuedAt = null,
        public ?string $strValidUntil = null,
        public bool $strIsLifetime = false,
        public ?string $sipNumber = null,
        public ?string $sipIssuedAt = null,
        public ?string $sipValidUntil = null,
        public ?string $ihsPractitionerId = null,
        public ?string $bpjsDpjpCode = null,
        public ?string $specialty = null,
        public ?string $specialtyCode = null,
        public PractitionerEmploymentType $employmentType = PractitionerEmploymentType::PERMANENT,
        public bool $isActive = true,
        public ?string $fhirId = null,
    ) {}
}
