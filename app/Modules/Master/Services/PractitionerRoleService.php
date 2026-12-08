<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\SavePractitionerRoleDto;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Events\PractitionerRoleUpdated;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Schedule;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PractitionerRoleService
{
    public function __construct(
        private readonly FhirPractitionerRolePayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function attach(
        Practitioner $practitioner,
        SavePractitionerRoleDto $dto,
        ?string $actorUserId = null,
    ): PractitionerRole {
        $tenantId = (string) TenantContext::id();
        [$organizationId, $healthcareServiceId, $locationId] = $this->resolveAndValidateReferences($dto);

        $this->assertNoDuplicateAssignment(
            practitionerId: $practitioner->id,
            organizationId: $organizationId,
            healthcareServiceId: $healthcareServiceId,
            roleCode: $dto->roleCode->value,
        );

        return DB::transaction(function () use (
            $practitioner,
            $dto,
            $organizationId,
            $healthcareServiceId,
            $locationId,
            $tenantId,
            $actorUserId,
        ): PractitionerRole {
            Practitioner::query()->whereKey($practitioner->id)->lockForUpdate()->first();

            $hasActivePrimary = PractitionerRole::query()
                ->where('practitioner_id', $practitioner->id)
                ->where('is_active', true)
                ->where('is_primary', true)
                ->exists();

            $isPrimary = $dto->isActive && ($dto->isPrimary || ! $hasActivePrimary);

            if ($isPrimary) {
                $this->clearPrimaryForPractitioner($practitioner->id);
            }

            /** @var PractitionerRole $role */
            $role = PractitionerRole::query()->create([
                'practitioner_id' => $practitioner->id,
                'organization_id' => $organizationId,
                'healthcare_service_id' => $healthcareServiceId,
                'role_code' => $dto->roleCode,
                'specialty_code' => $this->nullableTrim($dto->specialtyCode),
                'specialty_display' => $this->nullableTrim($dto->specialtyDisplay),
                'location_id' => $locationId,
                'sip_number' => $this->nullableTrim($dto->sipNumber),
                'sip_valid_until' => $dto->sipValidUntil,
                'is_primary' => $isPrimary,
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'phone' => $this->nullableTrim($dto->phone),
                'email' => $this->nullableTrim($dto->email),
                'notes' => $this->nullableTrim($dto->notes),
                'is_active' => $dto->isActive,
                'fhir_id' => $this->nullableTrim($dto->fhirId),
            ]);

            $this->syncFhirPayload($role);

            $this->auditLogger->log(
                eventType: 'master.practitioner_role.created',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'practitioner_role_id' => $role->id,
                    'organization_id' => $organizationId,
                    'healthcare_service_id' => $healthcareServiceId,
                    'role_code' => $dto->roleCode->value,
                    'is_primary' => $isPrimary,
                ],
            );

            event(new PractitionerRoleUpdated($role->id, $practitioner->id, $tenantId));

            return $role->refresh()->load(['organization', 'healthcareService', 'location']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function update(
        Practitioner $practitioner,
        PractitionerRole $role,
        SavePractitionerRoleDto $dto,
        ?string $actorUserId = null,
    ): PractitionerRole {
        $this->assertBelongsToPractitioner($practitioner, $role);
        $tenantId = (string) TenantContext::id();

        if ($role->is_active && ! $dto->isActive) {
            $this->assertNoActiveSchedules($role->id);
        }

        [$organizationId, $healthcareServiceId, $locationId] = $this->resolveAndValidateReferences($dto);

        $this->assertNoDuplicateAssignment(
            practitionerId: $practitioner->id,
            organizationId: $organizationId,
            healthcareServiceId: $healthcareServiceId,
            roleCode: $dto->roleCode->value,
            ignoreRoleId: $role->id,
        );

        return DB::transaction(function () use (
            $practitioner,
            $role,
            $dto,
            $organizationId,
            $healthcareServiceId,
            $locationId,
            $tenantId,
            $actorUserId,
        ): PractitionerRole {
            Practitioner::query()->whereKey($practitioner->id)->lockForUpdate()->first();

            $wasPrimary = $role->is_primary;
            $isPrimary = $dto->isActive && $dto->isPrimary;

            if ($isPrimary && ! $wasPrimary) {
                $this->clearPrimaryForPractitioner($practitioner->id, exceptId: $role->id);
            }

            $role->forceFill([
                'organization_id' => $organizationId,
                'healthcare_service_id' => $healthcareServiceId,
                'role_code' => $dto->roleCode,
                'specialty_code' => $this->nullableTrim($dto->specialtyCode),
                'specialty_display' => $this->nullableTrim($dto->specialtyDisplay),
                'location_id' => $locationId,
                'sip_number' => $this->nullableTrim($dto->sipNumber),
                'sip_valid_until' => $dto->sipValidUntil,
                'is_primary' => $isPrimary,
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'phone' => $this->nullableTrim($dto->phone),
                'email' => $this->nullableTrim($dto->email),
                'notes' => $this->nullableTrim($dto->notes),
                'is_active' => $dto->isActive,
                'fhir_id' => $this->nullableTrim($dto->fhirId),
            ])->save();

            if ($wasPrimary && ! $isPrimary) {
                $this->promoteFallbackPrimary($practitioner->id, exceptId: $role->id);
            }

            $this->syncFhirPayload($role);

            $this->auditLogger->log(
                eventType: 'master.practitioner_role.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'practitioner_role_id' => $role->id,
                    'organization_id' => $organizationId,
                    'healthcare_service_id' => $healthcareServiceId,
                    'role_code' => $dto->roleCode->value,
                    'is_primary' => $role->is_primary,
                    'is_active' => $role->is_active,
                ],
            );

            event(new PractitionerRoleUpdated($role->id, $practitioner->id, $tenantId));

            return $role->refresh()->load(['organization', 'healthcareService', 'location']);
        });
    }

    /**
     * Atomically switches primary assignment for a practitioner.
     *
     * @throws ValidationException
     */
    public function setPrimary(
        Practitioner $practitioner,
        PractitionerRole $role,
        ?string $actorUserId = null,
    ): PractitionerRole {
        $this->assertBelongsToPractitioner($practitioner, $role);

        if (! $role->is_active) {
            throw ValidationException::withMessages([
                'is_primary' => 'Penugasan nonaktif tidak dapat dijadikan penugasan utama.',
            ]);
        }

        $tenantId = (string) TenantContext::id();

        return DB::transaction(function () use ($practitioner, $role, $tenantId, $actorUserId): PractitionerRole {
            Practitioner::query()->whereKey($practitioner->id)->lockForUpdate()->first();

            $this->clearPrimaryForPractitioner($practitioner->id, exceptId: $role->id);
            $role->forceFill(['is_primary' => true])->save();
            $this->syncFhirPayload($role);

            $this->auditLogger->log(
                eventType: 'master.practitioner_role.primary_changed',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'practitioner_role_id' => $role->id,
                ],
            );

            event(new PractitionerRoleUpdated($role->id, $practitioner->id, $tenantId));

            return $role->refresh();
        });
    }

    /**
     * Toggles active state with hard-guard against active schedules and automatic primary fallback.
     *
     * @throws ValidationException
     */
    public function toggleActive(
        Practitioner $practitioner,
        PractitionerRole $role,
        ?string $actorUserId = null,
    ): PractitionerRole {
        $this->assertBelongsToPractitioner($practitioner, $role);

        $targetActive = ! $role->is_active;
        if (! $targetActive) {
            $this->assertNoActiveSchedules($role->id);
        }

        $tenantId = (string) TenantContext::id();

        return DB::transaction(function () use ($practitioner, $role, $targetActive, $tenantId, $actorUserId): PractitionerRole {
            Practitioner::query()->whereKey($practitioner->id)->lockForUpdate()->first();

            $wasPrimary = $role->is_primary;
            $hasOtherPrimary = PractitionerRole::query()
                ->where('practitioner_id', $practitioner->id)
                ->whereKeyNot($role->id)
                ->where('is_active', true)
                ->where('is_primary', true)
                ->exists();

            $role->forceFill([
                'is_active' => $targetActive,
                'is_primary' => $targetActive ? (! $hasOtherPrimary) : false,
            ])->save();

            if (! $targetActive && $wasPrimary) {
                $this->promoteFallbackPrimary($practitioner->id, exceptId: $role->id);
            }

            $this->syncFhirPayload($role);

            $this->auditLogger->log(
                eventType: 'master.practitioner_role.status_changed',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'practitioner_role_id' => $role->id,
                    'is_active' => $targetActive,
                ],
            );

            event(new PractitionerRoleUpdated($role->id, $practitioner->id, $tenantId));

            return $role->refresh();
        });
    }

    /**
     * Permanently removes a role assignment only when it has never been referenced by any schedule.
     *
     * @throws ValidationException
     */
    public function detach(
        Practitioner $practitioner,
        PractitionerRole $role,
        ?string $actorUserId = null,
    ): void {
        $this->assertBelongsToPractitioner($practitioner, $role);

        $scheduleCount = Schedule::query()
            ->where('practitioner_role_id', $role->id)
            ->count();

        if ($scheduleCount > 0) {
            throw ValidationException::withMessages([
                'practitioner_role' => sprintf(
                    'Penugasan tidak dapat dihapus permanen karena memiliki %d riwayat jadwal praktik. Gunakan Nonaktifkan untuk menjaga jejak audit.',
                    $scheduleCount,
                ),
            ]);
        }

        DB::transaction(function () use ($practitioner, $role, $actorUserId): void {
            Practitioner::query()->whereKey($practitioner->id)->lockForUpdate()->first();

            $wasPrimary = $role->is_primary;
            $roleId = $role->id;
            $organizationId = $role->organization_id;
            $healthcareServiceId = $role->healthcare_service_id;

            $role->delete();

            if ($wasPrimary) {
                $this->promoteFallbackPrimary($practitioner->id);
            }

            $this->auditLogger->log(
                eventType: 'master.practitioner_role.deleted',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'practitioner_role_id' => $roleId,
                    'organization_id' => $organizationId,
                    'healthcare_service_id' => $healthcareServiceId,
                ],
            );
        });
    }

    public function syncFhirPayload(PractitionerRole $role): void
    {
        $role->forceFill([
            'fhir_payload' => $this->fhirBuilder->build($role),
        ])->save();
    }

    public function syncFhirPayloadForPractitioner(string $practitionerId): void
    {
        PractitionerRole::query()
            ->where('practitioner_id', $practitionerId)
            ->with(['practitioner', 'organization', 'healthcareService', 'location'])
            ->each(fn (PractitionerRole $role) => $this->syncFhirPayload($role));
    }

    public function syncFhirPayloadForOrganization(string $organizationId): void
    {
        PractitionerRole::query()
            ->where('organization_id', $organizationId)
            ->with(['practitioner', 'organization', 'healthcareService', 'location'])
            ->each(fn (PractitionerRole $role) => $this->syncFhirPayload($role));
    }

    public function syncFhirPayloadForHealthcareService(string $healthcareServiceId): void
    {
        PractitionerRole::query()
            ->where('healthcare_service_id', $healthcareServiceId)
            ->with(['practitioner', 'organization', 'healthcareService', 'location'])
            ->each(fn (PractitionerRole $role) => $this->syncFhirPayload($role));
    }

    public function syncFhirPayloadForLocation(string $locationId): void
    {
        PractitionerRole::query()
            ->where('location_id', $locationId)
            ->with(['practitioner', 'organization', 'healthcareService', 'location'])
            ->each(fn (PractitionerRole $role) => $this->syncFhirPayload($role));
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     *
     * @throws ValidationException
     */
    private function resolveAndValidateReferences(SavePractitionerRoleDto $dto): array
    {
        $organizationId = $this->nullableTrim($dto->organizationId);
        $healthcareServiceId = $this->nullableTrim($dto->healthcareServiceId);
        $locationId = $this->nullableTrim($dto->locationId);

        if ($organizationId === null && $healthcareServiceId === null) {
            throw ValidationException::withMessages([
                'organization_id' => 'Minimal salah satu dari Organisasi/Unit atau Layanan Kesehatan wajib dipilih.',
            ]);
        }

        $service = null;
        if ($healthcareServiceId !== null) {
            $service = HealthcareService::query()->find($healthcareServiceId);
            if ($service === null || ! $service->is_active) {
                throw ValidationException::withMessages([
                    'healthcare_service_id' => 'Layanan kesehatan tidak ditemukan atau tidak aktif.',
                ]);
            }

            if ($organizationId === null && $service->organization_id !== null) {
                $organizationId = $service->organization_id;
            } elseif ($organizationId !== null && $service->organization_id !== null && $organizationId !== $service->organization_id) {
                throw ValidationException::withMessages([
                    'healthcare_service_id' => 'Layanan kesehatan yang dipilih tidak berada di bawah organisasi tersebut.',
                ]);
            }
        }

        if ($organizationId !== null) {
            $organization = Organization::query()->find($organizationId);
            if ($organization === null || ! $organization->is_active) {
                throw ValidationException::withMessages([
                    'organization_id' => 'Organisasi / unit tidak ditemukan atau tidak aktif.',
                ]);
            }
        }

        if ($locationId !== null) {
            $location = Location::query()->find($locationId);
            if ($location === null || $location->fhir_status !== 'active') {
                throw ValidationException::withMessages([
                    'location_id' => 'Lokasi praktik tidak ditemukan atau tidak aktif.',
                ]);
            }

            $physicalType = $location->physical_type instanceof FhirLocationPhysicalType
                ? $location->physical_type
                : FhirLocationPhysicalType::tryFrom((string) $location->physical_type);

            if ($physicalType === FhirLocationPhysicalType::BD) {
                throw ValidationException::withMessages([
                    'location_id' => 'Lokasi bertipe Tempat Tidur (Bed) tidak dapat ditetapkan sebagai lokasi penugasan praktisi.',
                ]);
            }
        }

        return [$organizationId, $healthcareServiceId, $locationId];
    }

    /**
     * @throws ValidationException
     */
    private function assertNoDuplicateAssignment(
        string $practitionerId,
        ?string $organizationId,
        ?string $healthcareServiceId,
        string $roleCode,
        ?string $ignoreRoleId = null,
    ): void {
        $exists = PractitionerRole::query()
            ->where('practitioner_id', $practitionerId)
            ->where('role_code', $roleCode)
            ->when(
                $organizationId === null,
                fn ($q) => $q->whereNull('organization_id'),
                fn ($q) => $q->where('organization_id', $organizationId),
            )
            ->when(
                $healthcareServiceId === null,
                fn ($q) => $q->whereNull('healthcare_service_id'),
                fn ($q) => $q->where('healthcare_service_id', $healthcareServiceId),
            )
            ->when($ignoreRoleId !== null, fn ($q) => $q->whereKeyNot($ignoreRoleId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'role_code' => 'Kombinasi penugasan Organisasi, Layanan Kesehatan, dan Peran FHIR tersebut sudah terdaftar untuk praktisi ini.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertBelongsToPractitioner(Practitioner $practitioner, PractitionerRole $role): void
    {
        if ($role->practitioner_id !== $practitioner->id) {
            throw ValidationException::withMessages([
                'practitioner_role' => 'Penugasan tidak sesuai dengan praktisi yang dipilih.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertNoActiveSchedules(string $practitionerRoleId): void
    {
        $activeCount = Schedule::query()
            ->where('practitioner_role_id', $practitionerRoleId)
            ->where('is_active', true)
            ->count();

        if ($activeCount > 0) {
            throw ValidationException::withMessages([
                'is_active' => sprintf(
                    'Penugasan tidak dapat dinonaktifkan karena masih memiliki %d jadwal praktik aktif.',
                    $activeCount,
                ),
            ]);
        }
    }

    private function clearPrimaryForPractitioner(string $practitionerId, ?string $exceptId = null): void
    {
        PractitionerRole::query()
            ->where('practitioner_id', $practitionerId)
            ->where('is_primary', true)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->update(['is_primary' => false]);
    }

    private function promoteFallbackPrimary(string $practitionerId, ?string $exceptId = null): void
    {
        $fallback = PractitionerRole::query()
            ->where('practitioner_id', $practitionerId)
            ->where('is_active', true)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderBy('created_at')
            ->first();

        if ($fallback !== null) {
            $fallback->forceFill(['is_primary' => true])->save();
            $this->syncFhirPayload($fallback);
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
