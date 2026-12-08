<?php

declare(strict_types=1);

namespace App\Modules\Master\Listeners;

use App\Modules\Master\Domain\Events\HealthcareServiceUpdated;
use App\Modules\Master\Domain\Events\LocationUpdated;
use App\Modules\Master\Domain\Events\OrganizationUpdated;
use App\Modules\Master\Domain\Events\PractitionerUpdated;
use App\Modules\Master\Services\PractitionerRoleService;

final class SyncPractitionerRoleFhirOnMasterChanged
{
    public function __construct(
        private readonly PractitionerRoleService $practitionerRoleService,
    ) {}

    public function handlePractitionerUpdated(PractitionerUpdated $event): void
    {
        $this->practitionerRoleService->syncFhirPayloadForPractitioner($event->practitionerId);
    }

    public function handleOrganizationUpdated(OrganizationUpdated $event): void
    {
        $this->practitionerRoleService->syncFhirPayloadForOrganization($event->organizationId);
    }

    public function handleHealthcareServiceUpdated(HealthcareServiceUpdated $event): void
    {
        $this->practitionerRoleService->syncFhirPayloadForHealthcareService($event->healthcareServiceId);
    }

    public function handleLocationUpdated(LocationUpdated $event): void
    {
        $this->practitionerRoleService->syncFhirPayloadForLocation($event->locationId);
    }
}
