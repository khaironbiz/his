<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\DTOs\SaveOrganizationManagerDto;
use App\Modules\Master\Domain\Events\OrganizationManagerAssigned;
use App\Modules\Master\Domain\Events\OrganizationManagerRevoked;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\OrganizationManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrganizationManagerService
{
    public function __construct(
        private readonly OrganizationService $organizationService,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function assign(
        Organization $organization,
        SaveOrganizationManagerDto $dto,
        ?string $actorUserId = null,
    ): OrganizationManager {
        $duplicateExists = OrganizationManager::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $dto->userId)
            ->where('role_title', $dto->roleTitle->value)
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'user_id' => 'Pengguna ini sudah memiliki penugasan jabatan yang sama pada organisasi tersebut.',
            ]);
        }

        $manager = DB::transaction(function () use ($organization, $dto, $actorUserId): OrganizationManager {
            if ($dto->isPrimary) {
                OrganizationManager::query()
                    ->where('organization_id', $organization->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            /** @var OrganizationManager $created */
            $created = OrganizationManager::query()->create([
                'organization_id' => $organization->id,
                'user_id' => $dto->userId,
                'role_title' => $dto->roleTitle,
                'custom_title' => $dto->customTitle,
                'is_primary' => $dto->isPrimary,
                'can_manage_sub_orgs' => $dto->canManageSubOrgs,
                'can_manage_locations' => $dto->canManageLocations,
                'can_manage_schedules' => $dto->canManageSchedules,
                'can_manage_staff' => $dto->canManageStaff,
                'can_approve_pr' => $dto->canApprovePr,
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'is_active' => $dto->isActive,
                'notes' => $dto->notes,
                'assigned_by' => $actorUserId,
            ]);

            $this->organizationService->syncFhirPayload($organization);

            $this->auditLogger->log(
                eventType: 'master.organization_manager.assigned',
                actorUserId: $actorUserId,
                metadata: [
                    'organization_id' => $organization->id,
                    'organization_code' => $organization->code,
                    'manager_id' => $created->id,
                    'user_id' => $created->user_id,
                    'role_title' => $dto->roleTitle->value,
                    'is_primary' => $dto->isPrimary,
                    'can_approve_pr' => $dto->canApprovePr,
                ],
            );

            return $created->load(['user', 'assignedBy']);
        });

        OrganizationManagerAssigned::dispatch(
            (string) $manager->tenant_id,
            (string) $manager->organization_id,
            (string) $manager->user_id,
            (string) $manager->id,
        );

        return $manager;
    }

    /**
     * @throws ValidationException
     */
    public function update(
        OrganizationManager $manager,
        SaveOrganizationManagerDto $dto,
        ?string $actorUserId = null,
    ): OrganizationManager {
        $duplicateExists = OrganizationManager::query()
            ->where('organization_id', $manager->organization_id)
            ->where('user_id', $dto->userId)
            ->where('role_title', $dto->roleTitle->value)
            ->whereKeyNot($manager->id)
            ->exists();

        if ($duplicateExists) {
            throw ValidationException::withMessages([
                'role_title' => 'Pengguna ini sudah memiliki penugasan jabatan yang sama pada organisasi tersebut.',
            ]);
        }

        $previousUserId = (string) $manager->user_id;

        $updated = DB::transaction(function () use ($manager, $dto, $actorUserId): OrganizationManager {
            if ($dto->isPrimary) {
                OrganizationManager::query()
                    ->where('organization_id', $manager->organization_id)
                    ->whereKeyNot($manager->id)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            $manager->forceFill([
                'user_id' => $dto->userId,
                'role_title' => $dto->roleTitle,
                'custom_title' => $dto->customTitle,
                'is_primary' => $dto->isPrimary,
                'can_manage_sub_orgs' => $dto->canManageSubOrgs,
                'can_manage_locations' => $dto->canManageLocations,
                'can_manage_schedules' => $dto->canManageSchedules,
                'can_manage_staff' => $dto->canManageStaff,
                'can_approve_pr' => $dto->canApprovePr,
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'is_active' => $dto->isActive,
                'notes' => $dto->notes,
            ])->save();

            $organization = $manager->organization()->firstOrFail();
            $this->organizationService->syncFhirPayload($organization);

            $this->auditLogger->log(
                eventType: 'master.organization_manager.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'organization_id' => $manager->organization_id,
                    'manager_id' => $manager->id,
                    'user_id' => $manager->user_id,
                    'role_title' => $dto->roleTitle->value,
                    'is_active' => $dto->isActive,
                ],
            );

            return $manager->refresh()->load(['user', 'assignedBy']);
        });

        OrganizationManagerAssigned::dispatch(
            (string) $updated->tenant_id,
            (string) $updated->organization_id,
            (string) $updated->user_id,
            (string) $updated->id,
        );

        if ($previousUserId !== (string) $updated->user_id) {
            OrganizationManagerRevoked::dispatch(
                (string) $updated->tenant_id,
                (string) $updated->organization_id,
                $previousUserId,
                (string) $updated->id,
            );
        }

        return $updated;
    }

    public function toggleActive(OrganizationManager $manager, ?string $actorUserId = null): OrganizationManager
    {
        $updated = DB::transaction(function () use ($manager, $actorUserId): OrganizationManager {
            $nextActive = ! $manager->is_active;
            $manager->forceFill([
                'is_active' => $nextActive,
                'is_primary' => $nextActive ? $manager->is_primary : false,
            ])->save();

            $organization = $manager->organization()->firstOrFail();
            $this->organizationService->syncFhirPayload($organization);

            $this->auditLogger->log(
                eventType: 'master.organization_manager.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'organization_id' => $manager->organization_id,
                    'manager_id' => $manager->id,
                    'user_id' => $manager->user_id,
                    'is_active' => $nextActive,
                ],
            );

            return $manager->refresh()->load(['user', 'assignedBy']);
        });

        if ($updated->is_active) {
            OrganizationManagerAssigned::dispatch(
                (string) $updated->tenant_id,
                (string) $updated->organization_id,
                (string) $updated->user_id,
                (string) $updated->id,
            );
        } else {
            OrganizationManagerRevoked::dispatch(
                (string) $updated->tenant_id,
                (string) $updated->organization_id,
                (string) $updated->user_id,
                (string) $updated->id,
            );
        }

        return $updated;
    }

    public function revoke(OrganizationManager $manager, ?string $actorUserId = null): void
    {
        $tenantId = (string) $manager->tenant_id;
        $organizationId = (string) $manager->organization_id;
        $userId = (string) $manager->user_id;
        $managerId = (string) $manager->id;

        DB::transaction(function () use ($manager, $actorUserId, $organizationId, $managerId, $userId): void {
            $organization = $manager->organization()->firstOrFail();
            $manager->delete();

            $this->organizationService->syncFhirPayload($organization);

            $this->auditLogger->log(
                eventType: 'master.organization_manager.revoked',
                actorUserId: $actorUserId,
                metadata: [
                    'organization_id' => $organizationId,
                    'manager_id' => $managerId,
                    'user_id' => $userId,
                ],
            );
        });

        OrganizationManagerRevoked::dispatch($tenantId, $organizationId, $userId, $managerId);
    }

    /**
     * Search active staff/users within the current tenant for organization manager assignment.
     * Returns an empty list unless at least 3 characters are provided.
     *
     * @return list<array{id: string, name: string, username: string, email: ?string}>
     */
    public function searchAssignableUsers(string $keyword, int $limit = 20): array
    {
        $trimmed = trim($keyword);
        if (mb_strlen($trimmed) < 3) {
            return [];
        }

        $pattern = '%'.mb_strtolower($trimmed).'%';

        return User::query()
            ->where('is_active', true)
            ->where(static function ($query) use ($pattern): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(username) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'username', 'email'])
            ->map(static fn (User $user): array => [
                'id' => (string) $user->id,
                'name' => (string) $user->name,
                'username' => (string) $user->username,
                'email' => $user->email !== null ? (string) $user->email : null,
            ])
            ->values()
            ->all();
    }
}
