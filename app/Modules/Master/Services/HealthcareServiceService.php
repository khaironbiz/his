<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveHealthcareServiceDto;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\HealthcareServiceLocationRole;
use App\Modules\Master\Domain\Events\HealthcareServiceUpdated;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\HealthcareServiceLocation;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Schedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HealthcareServiceService
{
    public function __construct(
        private readonly FhirHealthcareServicePayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function create(SaveHealthcareServiceDto $dto, ?string $actorUserId = null): HealthcareService
    {
        $organization = $dto->organizationId ? Organization::query()->findOrFail($dto->organizationId) : null;
        $locations = $this->resolveAssignableLocations($dto->locationIds);

        return DB::transaction(function () use ($dto, $organization, $locations, $actorUserId): HealthcareService {
            $fhirPayload = $this->fhirBuilder->build($dto, $organization, $locations);

            /** @var HealthcareService $service */
            $service = HealthcareService::query()->create([
                'organization_id' => $dto->organizationId,
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'category' => $dto->category,
                'queue_prefix' => $dto->queuePrefix !== null ? strtoupper($dto->queuePrefix) : null,
                'bpjs_poli_code' => $dto->bpjsPoliCode !== null ? strtoupper($dto->bpjsPoliCode) : null,
                'bpjs_subspesialis_code' => $dto->bpjsSubspesialisCode !== null ? strtoupper($dto->bpjsSubspesialisCode) : null,
                'fhir_id' => $dto->fhirId,
                'service_type_code' => $dto->serviceTypeCode,
                'service_type_display' => $dto->serviceTypeDisplay,
                'specialty_code' => $dto->specialtyCode,
                'specialty_display' => $dto->specialtyDisplay,
                'comment' => $dto->comment,
                'extra_details' => $dto->extraDetails,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'appointment_required' => $dto->appointmentRequired,
                'available_times' => $dto->availableTimes !== [] ? $dto->availableTimes : null,
                'not_available' => $dto->notAvailable !== [] ? $dto->notAvailable : null,
                'availability_exceptions' => $dto->availabilityExceptions,
                'fhir_payload' => $fhirPayload,
                'is_active' => $dto->isActive,
            ]);

            if ($dto->syncLocations && $locations->isNotEmpty()) {
                $this->syncLocationsDiff($service, $locations);
            }

            $service = $this->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service.created',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'code' => $service->code,
                    'category' => $dto->category->value,
                    'location_count' => $locations->count(),
                ],
            );

            return $service->load(['organization', 'locations', 'serviceLocations.location']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(
        HealthcareService $service,
        SaveHealthcareServiceDto $dto,
        ?string $actorUserId = null,
    ): HealthcareService {
        if ($dto->organizationId) {
            Organization::query()->findOrFail($dto->organizationId);
        }

        if ($service->is_active && ! $dto->isActive) {
            $this->assertCanDeactivateService($service);
        }

        $locations = $dto->syncLocations ? $this->resolveAssignableLocations($dto->locationIds) : null;

        return DB::transaction(function () use ($service, $dto, $locations, $actorUserId): HealthcareService {
            $service->forceFill([
                'organization_id' => $dto->organizationId,
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'category' => $dto->category,
                'queue_prefix' => $dto->queuePrefix !== null ? strtoupper($dto->queuePrefix) : null,
                'bpjs_poli_code' => $dto->bpjsPoliCode !== null ? strtoupper($dto->bpjsPoliCode) : null,
                'bpjs_subspesialis_code' => $dto->bpjsSubspesialisCode !== null ? strtoupper($dto->bpjsSubspesialisCode) : null,
                'fhir_id' => $dto->fhirId,
                'service_type_code' => $dto->serviceTypeCode,
                'service_type_display' => $dto->serviceTypeDisplay,
                'specialty_code' => $dto->specialtyCode,
                'specialty_display' => $dto->specialtyDisplay,
                'comment' => $dto->comment,
                'extra_details' => $dto->extraDetails,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'appointment_required' => $dto->appointmentRequired,
                'available_times' => $dto->availableTimes !== [] ? $dto->availableTimes : null,
                'not_available' => $dto->notAvailable !== [] ? $dto->notAvailable : null,
                'availability_exceptions' => $dto->availabilityExceptions,
                'is_active' => $dto->isActive,
            ])->save();

            if ($dto->syncLocations && $locations !== null) {
                $this->syncLocationsDiff($service, $locations);
            }

            $service = $this->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'code' => $service->code,
                    'category' => $dto->category->value,
                    'location_count' => $service->serviceLocations()->where('is_active', true)->count(),
                ],
            );

            event(new HealthcareServiceUpdated($service->id, (string) $service->tenant_id));

            return $service->refresh()->load(['organization', 'locations', 'serviceLocations.location']);
        });
    }

    /**
     * Update only operating hours (`available_times`, `not_available`, `availability_exceptions`)
     * without touching service metadata or location mappings.
     *
     * @param  list<array{daysOfWeek: list<string>, allDay: bool, availableStartTime?: string, availableEndTime?: string}>  $availableTimes
     * @param  list<array{description: string, during?: array{start?: string, end?: string}}>  $notAvailable
     */
    public function updateOperatingHours(
        HealthcareService $service,
        array $availableTimes,
        array $notAvailable,
        ?string $availabilityExceptions,
        ?string $actorUserId = null,
    ): HealthcareService {
        return DB::transaction(function () use ($service, $availableTimes, $notAvailable, $availabilityExceptions, $actorUserId): HealthcareService {
            $service->forceFill([
                'available_times' => $availableTimes !== [] ? $availableTimes : null,
                'not_available' => $notAvailable !== [] ? $notAvailable : null,
                'availability_exceptions' => $availabilityExceptions,
            ])->save();

            $service = $this->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service.hours_updated',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'code' => $service->code,
                    'available_time_blocks' => count($availableTimes),
                    'not_available_blocks' => count($notAvailable),
                ],
            );

            event(new HealthcareServiceUpdated($service->id, (string) $service->tenant_id));

            return $service->refresh()->load(['organization', 'locations', 'serviceLocations.location']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function toggleActive(HealthcareService $service, ?string $actorUserId = null): HealthcareService
    {
        $nextActive = ! $service->is_active;

        if (! $nextActive) {
            $this->assertCanDeactivateService($service);
        }

        return DB::transaction(function () use ($service, $nextActive, $actorUserId): HealthcareService {
            $service->forceFill([
                'is_active' => $nextActive,
            ])->save();

            $service = $this->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'code' => $service->code,
                    'is_active' => $nextActive,
                ],
            );

            event(new HealthcareServiceUpdated($service->id, (string) $service->tenant_id));

            return $service->refresh()->load(['organization', 'locations', 'serviceLocations.location']);
        });
    }

    /**
     * Rebuild and persist `fhir_payload` for a HealthcareService using its currently effective locations.
     */
    public function syncFhirPayload(HealthcareService $service): HealthcareService
    {
        $service->refresh()->load([
            'organization',
            'activeServiceLocations.location',
        ]);

        /** @var Collection<int, Location> $effectiveLocations */
        $effectiveLocations = $service->activeServiceLocations
            ->map(static fn (HealthcareServiceLocation $mapping): ?Location => $mapping->location)
            ->filter(static fn (?Location $loc): bool => $loc !== null && $loc->fhir_status === 'active')
            ->values();

        $dto = new SaveHealthcareServiceDto(
            code: (string) $service->code,
            name: (string) $service->name,
            category: $service->category,
            organizationId: $service->organization_id,
            fhirId: $service->fhir_id,
            serviceTypeCode: $service->service_type_code,
            serviceTypeDisplay: $service->service_type_display,
            specialtyCode: $service->specialty_code,
            specialtyDisplay: $service->specialty_display,
            comment: $service->comment,
            extraDetails: $service->extra_details,
            phone: $service->phone,
            email: $service->email,
            appointmentRequired: $service->appointment_required,
            locationIds: $effectiveLocations->pluck('id')->all(),
            availableTimes: $service->available_times ?? [],
            isActive: $service->is_active,
            queuePrefix: $service->queue_prefix,
            bpjsPoliCode: $service->bpjs_poli_code,
            bpjsSubspesialisCode: $service->bpjs_subspesialis_code,
            notAvailable: $service->not_available ?? [],
            availabilityExceptions: $service->availability_exceptions,
            syncLocations: false,
        );

        $fhirPayload = $this->fhirBuilder->build($dto, $service->organization, $effectiveLocations);

        $service->forceFill([
            'fhir_payload' => $fhirPayload,
        ])->save();

        return $service;
    }

    /**
     * Rebuild `fhir_payload` for all HealthcareServices referencing the given Location.
     */
    public function syncFhirPayloadForLocation(string $locationId): int
    {
        $serviceIds = HealthcareServiceLocation::query()
            ->where('location_id', $locationId)
            ->pluck('healthcare_service_id')
            ->unique()
            ->values();

        if ($serviceIds->isEmpty()) {
            return 0;
        }

        $services = HealthcareService::query()->whereIn('id', $serviceIds)->get();
        foreach ($services as $service) {
            $this->syncFhirPayload($service);
        }

        return $services->count();
    }

    /**
     * Rebuild `fhir_payload` for all HealthcareServices provided by the given Organization.
     */
    public function syncFhirPayloadForOrganization(string $organizationId): int
    {
        $services = HealthcareService::query()
            ->where('organization_id', $organizationId)
            ->get();

        foreach ($services as $service) {
            $this->syncFhirPayload($service);
        }

        return $services->count();
    }

    /**
     * @param  list<string>  $locationIds
     * @return Collection<int, Location>
     *
     * @throws ValidationException
     */
    private function resolveAssignableLocations(array $locationIds): Collection
    {
        $uniqueIds = array_values(array_unique(array_filter($locationIds)));
        if ($uniqueIds === []) {
            return collect();
        }

        $locations = Location::query()
            ->whereIn('id', $uniqueIds)
            ->orderBy('code')
            ->get();

        foreach ($locations as $location) {
            if ($location->physical_type === FhirLocationPhysicalType::BD) {
                throw ValidationException::withMessages([
                    'location_ids' => sprintf(
                        'Lokasi %s (%s) bertipe Bed (bd) tidak boleh dipetakan langsung ke Layanan Kesehatan. Petakan ke Bangsal (wa) atau Kamar/Ruang (ro).',
                        $location->name,
                        $location->code,
                    ),
                ]);
            }

            if ($location->fhir_status !== 'active') {
                throw ValidationException::withMessages([
                    'location_ids' => sprintf(
                        'Lokasi %s (%s) sedang tidak aktif (status FHIR: %s).',
                        $location->name,
                        $location->code,
                        $location->fhir_status,
                    ),
                ]);
            }
        }

        return $locations;
    }

    /**
     * Diff-based sync for bulk `location_ids` submission: preserves existing pivot UUIDs & metadata
     * for retained locations, validates active schedule guard before removing detached locations,
     * and ensures a single primary location when active mappings exist.
     *
     * @param  Collection<int, Location>  $locations
     *
     * @throws ValidationException
     */
    private function syncLocationsDiff(HealthcareService $service, Collection $locations): void
    {
        HealthcareService::query()->whereKey($service->id)->lockForUpdate()->first();

        $existingByLocationId = HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $service->id)
            ->get()
            ->keyBy('location_id');

        $desiredIds = $locations->pluck('id')->all();

        // 1. Guard & remove locations that are no longer in desiredIds
        foreach ($existingByLocationId as $existingLocationId => $mapping) {
            if (! in_array($existingLocationId, $desiredIds, true)) {
                $this->assertNoActiveSchedulesForServiceLocation($service->id, (string) $existingLocationId);
                $mapping->delete();
            }
        }

        // 2. Attach newly added locations
        $hasActivePrimary = HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $service->id)
            ->where('is_active', true)
            ->where('is_primary', true)
            ->exists();

        $order = (int) HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $service->id)
            ->max('sort_order');

        foreach ($locations as $location) {
            if ($existingByLocationId->has($location->id)) {
                continue;
            }

            $makePrimary = ! $hasActivePrimary;
            $order += 10;

            HealthcareServiceLocation::query()->create([
                'healthcare_service_id' => $service->id,
                'location_id' => $location->id,
                'location_role' => HealthcareServiceLocationRole::PRIMARY_SERVICE,
                'is_primary' => $makePrimary,
                'is_active' => true,
                'sort_order' => $order,
            ]);

            if ($makePrimary) {
                $hasActivePrimary = true;
            }
        }

        // 3. If primary was removed and active mappings still exist, promote the first one
        if (! $hasActivePrimary) {
            /** @var HealthcareServiceLocation|null $firstActive */
            $firstActive = HealthcareServiceLocation::query()
                ->where('healthcare_service_id', $service->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('created_at')
                ->first();

            if ($firstActive !== null) {
                $firstActive->forceFill(['is_primary' => true])->save();
            }
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertCanDeactivateService(HealthcareService $service): void
    {
        $activeScheduleCount = Schedule::query()
            ->where('is_active', true)
            ->whereHas('practitionerRole', static fn ($q) => $q->where('healthcare_service_id', $service->id))
            ->count();

        if ($activeScheduleCount > 0) {
            throw ValidationException::withMessages([
                'is_active' => sprintf(
                    'Layanan %s (%s) masih memiliki %d jadwal praktik aktif. Nonaktifkan jadwal terkait terlebih dahulu sebelum menonaktifkan layanan.',
                    $service->name,
                    $service->code,
                    $activeScheduleCount,
                ),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertNoActiveSchedulesForServiceLocation(string $serviceId, string $locationId): void
    {
        $activeScheduleCount = Schedule::query()
            ->where('is_active', true)
            ->where('location_id', $locationId)
            ->whereHas('practitionerRole', static fn ($q) => $q->where('healthcare_service_id', $serviceId))
            ->count();

        if ($activeScheduleCount > 0) {
            throw ValidationException::withMessages([
                'location_id' => sprintf(
                    'Lokasi tidak dapat dilepas karena masih digunakan oleh %d jadwal praktik aktif pada layanan ini. Pindahkan atau nonaktifkan jadwal terlebih dahulu.',
                    $activeScheduleCount,
                ),
            ]);
        }
    }
}
