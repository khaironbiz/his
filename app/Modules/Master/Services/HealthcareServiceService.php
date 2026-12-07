<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveHealthcareServiceDto;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\HealthcareServiceLocation;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HealthcareServiceService
{
    public function __construct(
        private readonly FhirHealthcareServicePayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function create(SaveHealthcareServiceDto $dto, ?string $actorUserId = null): HealthcareService
    {
        $organization = $dto->organizationId ? Organization::query()->findOrFail($dto->organizationId) : null;
        $locations = $this->resolveLocations($dto->locationIds);
        $fhirPayload = $this->fhirBuilder->build($dto, $organization, $locations);

        return DB::transaction(function () use ($dto, $locations, $fhirPayload, $actorUserId): HealthcareService {
            /** @var HealthcareService $service */
            $service = HealthcareService::query()->create([
                'organization_id' => $dto->organizationId,
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'category' => $dto->category,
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
                'fhir_payload' => $fhirPayload,
                'is_active' => $dto->isActive,
            ]);

            $this->syncLocations($service, $locations);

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

            return $service->load(['organization', 'locations']);
        });
    }

    public function update(
        HealthcareService $service,
        SaveHealthcareServiceDto $dto,
        ?string $actorUserId = null,
    ): HealthcareService {
        $organization = $dto->organizationId ? Organization::query()->findOrFail($dto->organizationId) : null;
        $locations = $this->resolveLocations($dto->locationIds);
        $fhirPayload = $this->fhirBuilder->build($dto, $organization, $locations);

        return DB::transaction(function () use ($service, $dto, $locations, $fhirPayload, $actorUserId): HealthcareService {
            $service->forceFill([
                'organization_id' => $dto->organizationId,
                'code' => strtoupper($dto->code),
                'name' => $dto->name,
                'category' => $dto->category,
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
                'fhir_payload' => $fhirPayload,
                'is_active' => $dto->isActive,
            ])->save();

            $this->syncLocations($service, $locations);

            $this->auditLogger->log(
                eventType: 'master.healthcare_service.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'code' => $service->code,
                    'category' => $dto->category->value,
                    'location_count' => $locations->count(),
                ],
            );

            return $service->refresh()->load(['organization', 'locations']);
        });
    }

    public function toggleActive(HealthcareService $service, ?string $actorUserId = null): HealthcareService
    {
        $service->loadMissing(['organization', 'locations']);
        $nextActive = ! $service->is_active;

        $dto = new SaveHealthcareServiceDto(
            code: $service->code,
            name: $service->name,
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
            locationIds: $service->locations->pluck('id')->all(),
            availableTimes: $service->available_times ?? [],
            isActive: $nextActive,
        );

        $fhirPayload = $this->fhirBuilder->build($dto, $service->organization, $service->locations);

        return DB::transaction(function () use ($service, $nextActive, $fhirPayload, $actorUserId): HealthcareService {
            $service->forceFill([
                'is_active' => $nextActive,
                'fhir_payload' => $fhirPayload,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.healthcare_service.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'healthcare_service_id' => $service->id,
                    'code' => $service->code,
                    'is_active' => $nextActive,
                ],
            );

            return $service->refresh()->load(['organization', 'locations']);
        });
    }

    /**
     * @param  list<string>  $locationIds
     * @return Collection<int, Location>
     */
    private function resolveLocations(array $locationIds): Collection
    {
        $uniqueIds = array_values(array_unique(array_filter($locationIds)));
        if ($uniqueIds === []) {
            return collect();
        }

        return Location::query()
            ->whereIn('id', $uniqueIds)
            ->orderBy('code')
            ->get();
    }

    /**
     * @param  Collection<int, Location>  $locations
     */
    private function syncLocations(HealthcareService $service, Collection $locations): void
    {
        HealthcareServiceLocation::query()
            ->where('healthcare_service_id', $service->id)
            ->delete();

        foreach ($locations as $location) {
            HealthcareServiceLocation::query()->create([
                'healthcare_service_id' => $service->id,
                'location_id' => $location->id,
            ]);
        }
    }
}
