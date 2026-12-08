<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\WardEncounterClass;

final readonly class SaveLocationDto
{
    public function __construct(
        public string $code,
        public string $name,
        public FhirLocationPhysicalType $physicalType,
        public ?string $organizationId = null,
        public ?string $parentId = null,
        public ?string $description = null,
        public string $mode = 'instance',
        public string $fhirStatus = 'active',
        public FhirLocationOperationalStatus $operationalStatus = FhirLocationOperationalStatus::UNOCCUPIED,
        public ?string $fhirId = null,
        public ?float $longitude = null,
        public ?float $latitude = null,
        public ?float $altitude = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $roomTariffId = null,
        public ?WardEncounterClass $encounterClass = null,
    ) {}
}
