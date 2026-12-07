<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\DTOs;

use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;

final readonly class CreateEncounterDto
{
    public function __construct(
        public string $patientId,
        public FhirEncounterClass $class,
        public string $dpjpPractitionerId,
        public string $locationId,
        public string $registeredByUserId,
        public FhirEncounterStatus $initialStatus = FhirEncounterStatus::ARRIVED,
        public FhirEncounterPriority $priority = FhirEncounterPriority::ROUTINE,
        public ?string $serviceProviderId = null,
        public ?string $payerId = null,
        public ?string $sepNumber = null,
        public string $admissionSource = 'self',
        public ?string $reasonText = null,
        public ?string $appointmentId = null,
        public ?string $queueNumber = null,
    ) {}
}
