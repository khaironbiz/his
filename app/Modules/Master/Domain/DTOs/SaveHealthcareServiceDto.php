<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;

final readonly class SaveHealthcareServiceDto
{
    /**
     * @param  list<string>  $locationIds
     * @param  list<array{daysOfWeek: list<string>, allDay: bool, availableStartTime?: string, availableEndTime?: string}>  $availableTimes
     * @param  list<array{description: string, during?: array{start?: string, end?: string}}>  $notAvailable
     */
    public function __construct(
        public string $code,
        public string $name,
        public FhirHealthcareServiceCategory $category,
        public ?string $organizationId = null,
        public ?string $fhirId = null,
        public ?string $serviceTypeCode = null,
        public ?string $serviceTypeDisplay = null,
        public ?string $specialtyCode = null,
        public ?string $specialtyDisplay = null,
        public ?string $comment = null,
        public ?string $extraDetails = null,
        public ?string $phone = null,
        public ?string $email = null,
        public bool $appointmentRequired = false,
        public array $locationIds = [],
        public array $availableTimes = [],
        public bool $isActive = true,
        public ?string $queuePrefix = null,
        public ?string $bpjsPoliCode = null,
        public ?string $bpjsSubspesialisCode = null,
        public array $notAvailable = [],
        public ?string $availabilityExceptions = null,
        public bool $syncLocations = true,
    ) {}
}
