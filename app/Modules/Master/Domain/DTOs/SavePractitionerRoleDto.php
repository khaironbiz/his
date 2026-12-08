<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;

final readonly class SavePractitionerRoleDto
{
    public function __construct(
        public ?string $organizationId = null,
        public ?string $healthcareServiceId = null,
        public FhirPractitionerRoleCode $roleCode = FhirPractitionerRoleCode::DOCTOR,
        public ?string $specialtyCode = null,
        public ?string $specialtyDisplay = null,
        public ?string $locationId = null,
        public ?string $sipNumber = null,
        public ?string $sipValidUntil = null,
        public bool $isPrimary = false,
        public ?string $effectiveFrom = null,
        public ?string $effectiveTo = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $notes = null,
        public bool $isActive = true,
        public ?string $fhirId = null,
    ) {}
}
