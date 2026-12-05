<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\FhirOrganizationType;

final readonly class SaveOrganizationDto
{
    public function __construct(
        public string $code,
        public string $name,
        public FhirOrganizationType $type,
        public ?string $parentId = null,
        public ?string $alias = null,
        public ?string $fhirId = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $website = null,
        public ?string $addressLine = null,
        public ?string $provinceCode = null,
        public ?string $cityCode = null,
        public ?string $districtCode = null,
        public ?string $villageCode = null,
        public ?string $postalCode = null,
        public bool $isActive = true,
    ) {}
}
