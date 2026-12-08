<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SaveOrganizationDto;
use App\Modules\Master\Domain\Events\OrganizationUpdated;
use App\Modules\Master\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

final class OrganizationService
{
    public function __construct(
        private readonly FhirOrganizationPayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function create(SaveOrganizationDto $dto, ?string $actorUserId = null): Organization
    {
        $parent = $dto->parentId ? Organization::query()->findOrFail($dto->parentId) : null;
        $fhirPayload = $this->fhirBuilder->build($dto, $parent);

        return DB::transaction(function () use ($dto, $fhirPayload, $actorUserId): Organization {
            /** @var Organization $organization */
            $organization = Organization::query()->create([
                'parent_id' => $dto->parentId,
                'code' => strtoupper($dto->code),
                'type_code' => $dto->type,
                'name' => $dto->name,
                'alias' => $dto->alias,
                'fhir_id' => $dto->fhirId,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'website' => $dto->website,
                'address_line' => $dto->addressLine,
                'province_code' => $dto->provinceCode,
                'city_code' => $dto->cityCode,
                'district_code' => $dto->districtCode,
                'village_code' => $dto->villageCode,
                'postal_code' => $dto->postalCode,
                'fhir_payload' => $fhirPayload,
                'is_active' => $dto->isActive,
            ]);

            $this->auditLogger->log(
                eventType: 'master.organization.created',
                actorUserId: $actorUserId,
                metadata: [
                    'organization_id' => $organization->id,
                    'code' => $organization->code,
                    'type_code' => $dto->type->value,
                ],
            );

            return $organization->load('parent');
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(Organization $organization, SaveOrganizationDto $dto, ?string $actorUserId = null): Organization
    {
        $this->assertNoCircularParent($organization, $dto->parentId);

        $parent = $dto->parentId ? Organization::query()->findOrFail($dto->parentId) : null;
        $activeManagers = $organization->activeManagers()->with('user')->get();
        $fhirPayload = $this->fhirBuilder->build($dto, $parent, $activeManagers);

        return DB::transaction(function () use ($organization, $dto, $fhirPayload, $actorUserId): Organization {
            $organization->forceFill([
                'parent_id' => $dto->parentId,
                'code' => strtoupper($dto->code),
                'type_code' => $dto->type,
                'name' => $dto->name,
                'alias' => $dto->alias,
                'fhir_id' => $dto->fhirId,
                'phone' => $dto->phone,
                'email' => $dto->email,
                'website' => $dto->website,
                'address_line' => $dto->addressLine,
                'province_code' => $dto->provinceCode,
                'city_code' => $dto->cityCode,
                'district_code' => $dto->districtCode,
                'village_code' => $dto->villageCode,
                'postal_code' => $dto->postalCode,
                'fhir_payload' => $fhirPayload,
                'is_active' => $dto->isActive,
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.organization.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'organization_id' => $organization->id,
                    'code' => $organization->code,
                    'type_code' => $dto->type->value,
                ],
            );

            Event::dispatch(new OrganizationUpdated($organization->id));

            return $organization->refresh()->load('parent');
        });
    }

    /**
     * Rebuild and persist `fhir_payload` for an existing Organization (e.g. after manager changes).
     */
    public function syncFhirPayload(Organization $organization): Organization
    {
        $organization->refresh()->load(['parent', 'activeManagers.user']);

        $dto = new SaveOrganizationDto(
            code: (string) $organization->code,
            name: (string) $organization->name,
            type: $organization->type_code,
            parentId: $organization->parent_id,
            alias: $organization->alias,
            fhirId: $organization->fhir_id,
            phone: $organization->phone,
            email: $organization->email,
            website: $organization->website,
            addressLine: $organization->address_line,
            provinceCode: $organization->province_code,
            cityCode: $organization->city_code,
            districtCode: $organization->district_code,
            villageCode: $organization->village_code,
            postalCode: $organization->postal_code,
            isActive: (bool) $organization->is_active,
        );

        $organization->forceFill([
            'fhir_payload' => $this->fhirBuilder->build(
                $dto,
                $organization->parent,
                $organization->activeManagers,
            ),
        ])->save();

        return $organization;
    }

    /**
     * @throws ValidationException
     */
    private function assertNoCircularParent(Organization $organization, ?string $candidateParentId): void
    {
        if ($candidateParentId === null) {
            return;
        }

        $cursorId = $candidateParentId;
        $visited = [$organization->id];

        while ($cursorId !== null) {
            if (in_array($cursorId, $visited, true)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Induk organisasi tidak boleh menunjuk ke dirinya sendiri atau unit turunannya.',
                ]);
            }
            $visited[] = $cursorId;
            $cursorId = Organization::query()->whereKey($cursorId)->value('parent_id');
        }
    }
}
