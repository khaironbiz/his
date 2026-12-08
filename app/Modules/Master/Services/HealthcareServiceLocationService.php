<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveHealthcareServiceLocationDto;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\HealthcareServiceLocation;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HealthcareServiceLocationService
{
    public function __construct(
        private readonly HealthcareServiceService $healthcareServiceService,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function attach(
        HealthcareService $service,
        SaveHealthcareServiceLocationDto $dto,
        ?string $actorUserId = null,
    ): HealthcareServiceLocation {
        /** @var Location $location */
        $location = Location::query()->findOrFail($dto->locationId);
        $this->assertLocationAssignable($location);

        $alreadyMapped = HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $service->id)
            ->where('location_id', $location->id)
            ->exists();

        if ($alreadyMapped) {
            throw ValidationException::withMessages([
                'location_id' => sprintf('Lokasi %s (%s) sudah terpetakan pada layanan ini.', $location->name, $location->code),
            ]);
        }

        return DB::transaction(function () use ($service, $location, $dto, $actorUserId): HealthcareServiceLocation {
            HealthcareService::query()->whereKey($service->id)->lockForUpdate()->first();

            $hasActivePrimary = HealthcareServiceLocation::query()
                ->where('healthcare_service_id', $service->id)
                ->where('is_active', true)
                ->where('is_primary', true)
                ->exists();

            $isPrimary = $dto->isActive && ($dto->isPrimary || ! $hasActivePrimary);

            if ($isPrimary) {
                $this->clearPrimaryForService($service->id);
            }

            /** @var HealthcareServiceLocation $mapping */
            $mapping = HealthcareServiceLocation::query()->create([
                'healthcare_service_id' => $service->id,
                'location_id' => $location->id,
                'location_role' => $dto->locationRole,
                'is_primary' => $isPrimary,
                'is_active' => $dto->isActive,
                'sort_order' => $dto->sortOrder,
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'notes' => $dto->notes,
            ]);

            $this->healthcareServiceService->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service_location.attached',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'healthcare_service_location_id' => $mapping->id,
                    'location_id' => $location->id,
                    'location_role' => $dto->locationRole->value,
                    'is_primary' => $isPrimary,
                ],
            );

            return $mapping->load('location');
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(
        HealthcareService $service,
        HealthcareServiceLocation $mapping,
        SaveHealthcareServiceLocationDto $dto,
        ?string $actorUserId = null,
    ): HealthcareServiceLocation {
        $this->assertBelongsToService($service, $mapping);

        if ($mapping->is_active && ! $dto->isActive) {
            $this->assertNoActiveSchedules($service->id, $mapping->location_id);
        }

        if (! $mapping->is_active && $dto->isActive) {
            /** @var Location $location */
            $location = Location::query()->findOrFail($mapping->location_id);
            $this->assertLocationAssignable($location);
        }

        return DB::transaction(function () use ($service, $mapping, $dto, $actorUserId): HealthcareServiceLocation {
            HealthcareService::query()->whereKey($service->id)->lockForUpdate()->first();

            $isPrimary = $dto->isActive && $dto->isPrimary;

            if ($isPrimary && ! $mapping->is_primary) {
                $this->clearPrimaryForService($service->id, exceptId: $mapping->id);
            }

            $mapping->forceFill([
                'location_role' => $dto->locationRole,
                'is_primary' => $isPrimary,
                'is_active' => $dto->isActive,
                'sort_order' => $dto->sortOrder,
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'notes' => $dto->notes,
            ])->save();

            $this->ensurePrimaryIfActiveExists($service->id);
            $this->healthcareServiceService->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service_location.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'healthcare_service_location_id' => $mapping->id,
                    'location_id' => $mapping->location_id,
                    'location_role' => $dto->locationRole->value,
                    'is_primary' => $mapping->is_primary,
                    'is_active' => $mapping->is_active,
                ],
            );

            return $mapping->refresh()->load('location');
        });
    }

    /**
     * @throws ValidationException
     */
    public function setPrimary(
        HealthcareService $service,
        HealthcareServiceLocation $mapping,
        ?string $actorUserId = null,
    ): HealthcareServiceLocation {
        $this->assertBelongsToService($service, $mapping);

        if (! $mapping->is_active) {
            throw ValidationException::withMessages([
                'is_primary' => 'Hanya pemetaan lokasi yang aktif yang dapat dijadikan Lokasi Utama.',
            ]);
        }

        /** @var Location $location */
        $location = Location::query()->findOrFail($mapping->location_id);
        $this->assertLocationAssignable($location);

        return DB::transaction(function () use ($service, $mapping, $actorUserId): HealthcareServiceLocation {
            HealthcareService::query()->whereKey($service->id)->lockForUpdate()->first();

            $this->clearPrimaryForService($service->id, exceptId: $mapping->id);

            $mapping->forceFill(['is_primary' => true])->save();

            $this->healthcareServiceService->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service_location.primary_set',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'healthcare_service_location_id' => $mapping->id,
                    'location_id' => $mapping->location_id,
                ],
            );

            return $mapping->refresh()->load('location');
        });
    }

    /**
     * @throws ValidationException
     */
    public function toggleActive(
        HealthcareService $service,
        HealthcareServiceLocation $mapping,
        ?string $actorUserId = null,
    ): HealthcareServiceLocation {
        $this->assertBelongsToService($service, $mapping);
        $nextActive = ! $mapping->is_active;

        if (! $nextActive) {
            $this->assertNoActiveSchedules($service->id, $mapping->location_id);
        } else {
            /** @var Location $location */
            $location = Location::query()->findOrFail($mapping->location_id);
            $this->assertLocationAssignable($location);
        }

        return DB::transaction(function () use ($service, $mapping, $nextActive, $actorUserId): HealthcareServiceLocation {
            HealthcareService::query()->whereKey($service->id)->lockForUpdate()->first();

            $mapping->forceFill([
                'is_active' => $nextActive,
                'is_primary' => $nextActive ? $mapping->is_primary : false,
            ])->save();

            $this->ensurePrimaryIfActiveExists($service->id);
            $this->healthcareServiceService->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service_location.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'healthcare_service_location_id' => $mapping->id,
                    'location_id' => $mapping->location_id,
                    'is_active' => $nextActive,
                ],
            );

            return $mapping->refresh()->load('location');
        });
    }

    /**
     * @throws ValidationException
     */
    public function detach(
        HealthcareService $service,
        HealthcareServiceLocation $mapping,
        ?string $actorUserId = null,
    ): void {
        $this->assertBelongsToService($service, $mapping);
        $this->assertNoActiveSchedules($service->id, $mapping->location_id);

        DB::transaction(function () use ($service, $mapping, $actorUserId): void {
            HealthcareService::query()->whereKey($service->id)->lockForUpdate()->first();

            $mappingId = $mapping->id;
            $locationId = $mapping->location_id;

            $mapping->delete();

            $this->ensurePrimaryIfActiveExists($service->id);
            $this->healthcareServiceService->syncFhirPayload($service);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service_location.detached',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'healthcare_service_location_id' => $mappingId,
                    'location_id' => $locationId,
                ],
            );
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertLocationAssignable(Location $location): void
    {
        if ($location->physical_type === FhirLocationPhysicalType::BD) {
            throw ValidationException::withMessages([
                'location_id' => sprintf(
                    'Lokasi %s (%s) bertipe Bed (bd) tidak boleh dipetakan langsung ke Layanan Kesehatan. Petakan ke Bangsal (wa) atau Kamar/Ruang (ro).',
                    $location->name,
                    $location->code,
                ),
            ]);
        }

        if ($location->fhir_status !== 'active') {
            throw ValidationException::withMessages([
                'location_id' => sprintf(
                    'Lokasi %s (%s) tidak berstatus aktif (status FHIR: %s).',
                    $location->name,
                    $location->code,
                    $location->fhir_status,
                ),
            ]);
        }
    }

    private function assertBelongsToService(HealthcareService $service, HealthcareServiceLocation $mapping): void
    {
        abort_unless(
            $mapping->healthcare_service_id === $service->id,
            404,
            'Pemetaan lokasi tidak ditemukan pada layanan kesehatan ini.',
        );
    }

    /**
     * @throws ValidationException
     */
    private function assertNoActiveSchedules(string $serviceId, string $locationId): void
    {
        $activeScheduleCount = Schedule::query()
            ->where('is_active', true)
            ->where('location_id', $locationId)
            ->whereHas('practitionerRole', static fn ($q) => $q->where('healthcare_service_id', $serviceId))
            ->count();

        if ($activeScheduleCount > 0) {
            throw ValidationException::withMessages([
                'location_id' => sprintf(
                    'Lokasi tidak dapat dilepas atau dinonaktifkan karena masih digunakan oleh %d jadwal praktik aktif pada layanan ini. Pindahkan atau nonaktifkan jadwal terlebih dahulu.',
                    $activeScheduleCount,
                ),
            ]);
        }
    }

    private function clearPrimaryForService(string $serviceId, ?string $exceptId = null): void
    {
        HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $serviceId)
            ->where('is_primary', true)
            ->when($exceptId !== null, static fn ($q) => $q->where('id', '!=', $exceptId))
            ->update(['is_primary' => false]);
    }

    private function ensurePrimaryIfActiveExists(string $serviceId): void
    {
        $hasPrimary = HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $serviceId)
            ->where('is_active', true)
            ->where('is_primary', true)
            ->exists();

        if ($hasPrimary) {
            return;
        }

        /** @var HealthcareServiceLocation|null $candidate */
        $candidate = HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $serviceId)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->first();

        if ($candidate !== null) {
            $candidate->forceFill(['is_primary' => true])->save();
        }
    }
}
