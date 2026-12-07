<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\ScheduleSlot;
use Illuminate\Support\Collection;

interface EncounterMasterLookupInterface
{
    /**
     * @return Collection<int, Practitioner>
     */
    public function listActivePractitioners(): Collection;

    public function findPractitioner(string $practitionerId): ?Practitioner;

    public function findPractitionerByUserId(string $userId): ?Practitioner;

    /**
     * @param  list<FhirLocationPhysicalType>|null  $physicalTypes
     * @return Collection<int, Location>
     */
    public function listActiveLocations(?array $physicalTypes = null, ?FhirLocationOperationalStatus $operationalStatus = null): Collection;

    public function findLocation(string $locationId): ?Location;

    /**
     * @return Collection<int, Organization>
     */
    public function listActiveOrganizations(): Collection;

    public function findOrganization(string $organizationId): ?Organization;

    /**
     * @return Collection<int, Payer>
     */
    public function listActivePayers(): Collection;

    public function findPayer(string $payerId): ?Payer;

    /**
     * @return Collection<int, ScheduleSlot>
     */
    public function listAvailableScheduleSlots(?string $date = null): Collection;

    public function findScheduleSlot(string $slotId): ?ScheduleSlot;

    public function lockAndAssertBedAvailable(string $locationId): Location;

    public function lockAndAssertSlotFree(string $slotId): ScheduleSlot;

    public function nextDocumentSequence(string $docType, string $prefix, int $padding = 4): string;
}
