<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveLocationDto;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Events\LocationUpdated;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

final class LocationService
{
    public function __construct(
        private readonly FhirLocationPayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function create(SaveLocationDto $dto, ?string $actorUserId = null): Location
    {
        $organization = $dto->organizationId ? Organization::query()->findOrFail($dto->organizationId) : null;
        $parent = $dto->parentId ? Location::query()->findOrFail($dto->parentId) : null;

        // Inherit managing organization from parent if not explicitly selected
        if ($organization === null && $parent?->organization_id !== null) {
            $organization = Organization::query()->find($parent->organization_id);
        }

        $fhirPayload = $this->fhirBuilder->build($dto, $organization, $parent);

        return DB::transaction(function () use ($dto, $organization, $fhirPayload, $actorUserId): Location {
            /** @var Location $location */
            $location = Location::query()->create([
                'parent_id' => $dto->parentId,
                'organization_id' => $organization?->id,
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'description' => $dto->description,
                'physical_type' => $dto->physicalType,
                'mode' => $dto->mode,
                'fhir_status' => $dto->fhirStatus,
                'operational_status' => $dto->operationalStatus,
                'status' => $dto->operationalStatus->internalStatus(),
                'fhir_id' => $dto->fhirId,
                'longitude' => $dto->longitude,
                'latitude' => $dto->latitude,
                'altitude' => $dto->altitude,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'fhir_payload' => $fhirPayload,
            ]);

            $this->auditLogger->log(
                eventType: 'master.location.created',
                actorUserId: $actorUserId,
                metadata: [
                    'location_id' => $location->id,
                    'code' => $location->code,
                    'physical_type' => $dto->physicalType->value,
                    'organization_id' => $organization?->id,
                ],
            );

            return $location->load(['organization', 'parent']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(Location $location, SaveLocationDto $dto, ?string $actorUserId = null): Location
    {
        $this->assertNoCircularParent($location, $dto->parentId);

        $organization = $dto->organizationId ? Organization::query()->findOrFail($dto->organizationId) : null;
        $parent = $dto->parentId ? Location::query()->findOrFail($dto->parentId) : null;

        if ($organization === null && $parent?->organization_id !== null) {
            $organization = Organization::query()->find($parent->organization_id);
        }

        $fhirPayload = $this->fhirBuilder->build($dto, $organization, $parent);

        return DB::transaction(function () use ($location, $dto, $organization, $fhirPayload, $actorUserId): Location {
            $location->forceFill([
                'parent_id' => $dto->parentId,
                'organization_id' => $organization?->id,
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'description' => $dto->description,
                'physical_type' => $dto->physicalType,
                'mode' => $dto->mode,
                'fhir_status' => $dto->fhirStatus,
                'operational_status' => $dto->operationalStatus,
                'status' => $dto->operationalStatus->internalStatus(),
                'fhir_id' => $dto->fhirId,
                'longitude' => $dto->longitude,
                'latitude' => $dto->latitude,
                'altitude' => $dto->altitude,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'fhir_payload' => $fhirPayload,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.location.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'location_id' => $location->id,
                    'code' => $location->code,
                    'physical_type' => $dto->physicalType->value,
                ],
            );

            Event::dispatch(new LocationUpdated($location->id));

            return $location->refresh()->load(['organization', 'parent']);
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertNoCircularParent(Location $location, ?string $candidateParentId): void
    {
        if ($candidateParentId === null) {
            return;
        }

        $cursorId = $candidateParentId;
        $visited = [$location->id];

        while ($cursorId !== null) {
            if (in_array($cursorId, $visited, true)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Induk lokasi tidak boleh menunjuk ke dirinya sendiri atau lokasi turunannya.',
                ]);
            }
            $visited[] = $cursorId;
            $cursorId = Location::query()->whereKey($cursorId)->value('parent_id');
        }
    }

    public function updateOperationalStatus(
        Location $location,
        FhirLocationOperationalStatus $operationalStatus,
        ?string $actorUserId = null,
    ): Location {
        $location->loadMissing(['organization', 'parent']);

        $dto = new SaveLocationDto(
            code: $location->code,
            name: $location->name,
            physicalType: $location->physical_type,
            organizationId: $location->organization_id,
            parentId: $location->parent_id,
            description: $location->description,
            mode: $location->mode,
            fhirStatus: $location->fhir_status,
            operationalStatus: $operationalStatus,
            fhirId: $location->fhir_id,
            longitude: $location->longitude,
            latitude: $location->latitude,
            altitude: $location->altitude,
            phone: $location->phone,
            email: $location->email,
        );

        $fhirPayload = $this->fhirBuilder->build($dto, $location->organization, $location->parent);

        return DB::transaction(function () use ($location, $operationalStatus, $fhirPayload, $actorUserId): Location {
            $location->forceFill([
                'operational_status' => $operationalStatus,
                'status' => $operationalStatus->internalStatus(),
                'fhir_payload' => $fhirPayload,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.location.status_updated',
                actorUserId: $actorUserId,
                metadata: [
                    'location_id' => $location->id,
                    'code' => $location->code,
                    'operational_status' => $operationalStatus->value,
                ],
            );

            return $location->refresh();
        });
    }
}
