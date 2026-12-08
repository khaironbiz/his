<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Contracts\DocumentSequenceGeneratorInterface;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\ScheduleSlot;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class EncounterMasterLookupService implements EncounterMasterLookupInterface
{
    public function __construct(
        private readonly DocumentSequenceGeneratorInterface $sequenceGenerator,
    ) {}

    public function listActivePractitioners(): Collection
    {
        return Practitioner::query()
            ->with('profession')
            ->where('is_active', true)
            ->orderBy('full_name')
            ->get();
    }

    public function findPractitioner(string $practitionerId): ?Practitioner
    {
        return Practitioner::query()->with('profession')->find($practitionerId);
    }

    public function findPractitionerByUserId(string $userId): ?Practitioner
    {
        return Practitioner::query()
            ->with('profession')
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();
    }

    public function listActiveLocations(
        ?array $physicalTypes = null,
        ?FhirLocationOperationalStatus $operationalStatus = null,
    ): Collection {
        $query = Location::query()
            ->with(['parent.parent', 'organization'])
            ->where('fhir_status', 'active')
            ->orderBy('name');

        if ($physicalTypes !== null && $physicalTypes !== []) {
            $query->whereIn(
                'physical_type',
                array_map(static fn (FhirLocationPhysicalType $type): string => $type->value, $physicalTypes),
            );
        }

        if ($operationalStatus !== null) {
            $query->where('operational_status', $operationalStatus->value);
        }

        return $query->get();
    }

    public function findLocation(string $locationId): ?Location
    {
        return Location::query()->with(['parent', 'organization'])->find($locationId);
    }

    public function listActiveOrganizations(): Collection
    {
        return Organization::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function findOrganization(string $organizationId): ?Organization
    {
        return Organization::query()->find($organizationId);
    }

    public function listActivePayers(): Collection
    {
        return Payer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function findPayer(string $payerId): ?Payer
    {
        return Payer::query()->find($payerId);
    }

    public function listAvailableScheduleSlots(?string $date = null): Collection
    {
        $query = ScheduleSlot::query()
            ->with(['schedule.practitionerRole.practitioner', 'schedule.practitionerRole.organization', 'schedule.location'])
            ->where('status', 'free')
            ->orderBy('start_at');

        if ($date !== null && $date !== '') {
            $query->whereDate('start_at', $date);
        } else {
            $query->where('start_at', '>=', now()->startOfDay());
        }

        return $query->limit(100)->get();
    }

    public function findScheduleSlot(string $slotId): ?ScheduleSlot
    {
        return ScheduleSlot::query()
            ->with(['schedule.practitionerRole.practitioner', 'schedule.practitionerRole.organization', 'schedule.location'])
            ->find($slotId);
    }

    /**
     * @throws ValidationException
     */
    public function lockAndAssertBedAvailable(string $locationId): Location
    {
        /** @var Location|null $location */
        $location = Location::query()
            ->with(['parent', 'organization'])
            ->whereKey($locationId)
            ->lockForUpdate()
            ->first();

        if ($location === null) {
            throw ValidationException::withMessages([
                'location_id' => 'Lokasi bed tidak ditemukan di rumah sakit ini.',
            ]);
        }

        if ($location->physical_type !== FhirLocationPhysicalType::BD) {
            throw ValidationException::withMessages([
                'location_id' => 'Kunjungan Rawat Inap wajib memilih lokasi bertipe Bed (bd).',
            ]);
        }

        if ($location->fhir_status !== 'active' || $location->operational_status !== FhirLocationOperationalStatus::UNOCCUPIED) {
            throw ValidationException::withMessages([
                'location_id' => 'Bed yang dipilih sedang terisi atau tidak tersedia (status bukan Unoccupied).',
            ]);
        }

        return $location;
    }

    /**
     * @throws ValidationException
     */
    public function lockAndAssertSlotFree(string $slotId): ScheduleSlot
    {
        /** @var ScheduleSlot|null $slot */
        $slot = ScheduleSlot::query()
            ->with(['schedule.practitionerRole.practitioner', 'schedule.practitionerRole.organization', 'schedule.location'])
            ->whereKey($slotId)
            ->lockForUpdate()
            ->first();

        if ($slot === null) {
            throw ValidationException::withMessages([
                'schedule_slot_id' => 'Slot jadwal praktik tidak ditemukan.',
            ]);
        }

        if ($slot->status !== 'free') {
            throw ValidationException::withMessages([
                'schedule_slot_id' => 'Slot jadwal yang dipilih sudah terpesan atau diblokir.',
            ]);
        }

        return $slot;
    }

    public function nextDocumentSequence(string $docType, string $prefix, int $padding = 4): string
    {
        return $this->sequenceGenerator->next(
            docType: $docType,
            defaultPrefix: $prefix,
            padding: $padding,
        );
    }
}
