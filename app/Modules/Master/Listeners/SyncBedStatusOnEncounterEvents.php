<?php

declare(strict_types=1);

namespace App\Modules\Master\Listeners;

use App\Modules\Clinical\Domain\Events\EncounterCancelled;
use App\Modules\Clinical\Domain\Events\EncounterDischarged;
use App\Modules\Clinical\Domain\Events\EncounterLocationAssigned;
use App\Modules\Clinical\Domain\Events\EncounterLocationTransferred;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Services\LocationService;

final class SyncBedStatusOnEncounterEvents
{
    public function __construct(
        private readonly LocationService $locationService,
    ) {}

    public function handleAssigned(EncounterLocationAssigned $event): void
    {
        if ($event->encounterClass !== 'RI') {
            return;
        }

        $this->updateBedIfPhysicalBed($event->locationId, FhirLocationOperationalStatus::OCCUPIED, $event->actorUserId);
    }

    public function handleTransferred(EncounterLocationTransferred $event): void
    {
        if ($event->encounterClass !== 'RI') {
            return;
        }

        if ($event->previousLocationId !== null && $event->previousLocationId !== $event->newLocationId) {
            $this->updateBedIfPhysicalBed($event->previousLocationId, FhirLocationOperationalStatus::HOUSEKEEPING, $event->actorUserId);
        }

        $this->updateBedIfPhysicalBed($event->newLocationId, FhirLocationOperationalStatus::OCCUPIED, $event->actorUserId);
    }

    public function handleDischarged(EncounterDischarged $event): void
    {
        if ($event->encounterClass !== 'RI' || $event->locationId === null) {
            return;
        }

        $this->updateBedIfPhysicalBed($event->locationId, FhirLocationOperationalStatus::HOUSEKEEPING, $event->actorUserId);
    }

    public function handleCancelled(EncounterCancelled $event): void
    {
        if ($event->encounterClass !== 'RI' || $event->locationId === null) {
            return;
        }

        $target = $event->wasOccupied
            ? FhirLocationOperationalStatus::HOUSEKEEPING
            : FhirLocationOperationalStatus::UNOCCUPIED;

        $this->updateBedIfPhysicalBed($event->locationId, $target, $event->actorUserId);
    }

    private function updateBedIfPhysicalBed(
        string $locationId,
        FhirLocationOperationalStatus $status,
        ?string $actorUserId,
    ): void {
        /** @var Location|null $location */
        $location = Location::query()->find($locationId);
        if ($location === null || $location->physical_type !== FhirLocationPhysicalType::BD) {
            return;
        }

        $this->locationService->updateOperationalStatus($location, $status, $actorUserId);
    }
}
