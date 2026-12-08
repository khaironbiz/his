<?php

declare(strict_types=1);

namespace App\Modules\Master\Listeners;

use App\Modules\Master\Domain\Events\LocationUpdated;
use App\Modules\Master\Domain\Events\OrganizationUpdated;
use App\Modules\Master\Services\HealthcareServiceService;

final class SyncHealthcareServiceFhirOnMasterChanged
{
    public function __construct(
        private readonly HealthcareServiceService $healthcareServiceService,
    ) {}

    public function handleLocationUpdated(LocationUpdated $event): void
    {
        $this->healthcareServiceService->syncFhirPayloadForLocation($event->locationId);
    }

    public function handleOrganizationUpdated(OrganizationUpdated $event): void
    {
        $this->healthcareServiceService->syncFhirPayloadForOrganization($event->organizationId);
    }
}
