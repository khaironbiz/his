<?php

declare(strict_types=1);

namespace App\Modules\IAM\Listeners;

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Domain\Events\OrganizationManagerAssigned;
use App\Modules\Master\Domain\Events\OrganizationManagerRevoked;
use Illuminate\Support\Str;

/**
 * Synchronizes the `org_manager` IAM role for a user whenever their structural
 * organization manager assignments change in the Master module (No Cross-Module Eloquent Mutation).
 */
final class SyncOrgManagerRoleOnOrganizationManagerChanged
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
    ) {}

    public function handleAssigned(OrganizationManagerAssigned $event): void
    {
        $this->syncRoleForUser($event->userId, $event->tenantId);
    }

    public function handleRevoked(OrganizationManagerRevoked $event): void
    {
        $this->syncRoleForUser($event->userId, $event->tenantId);
    }

    private function syncRoleForUser(string $userId, string $tenantId): void
    {
        /** @var User|null $user */
        $user = User::query()->find($userId);
        if ($user === null) {
            return;
        }

        $role = Role::query()->firstOrCreate(
            ['code' => 'org_manager'],
            [
                'name' => 'Manager Organisasi',
                'is_system' => true,
            ],
        );

        $hasActiveAssignment = $this->organizationScope->hasAnyActiveAssignment($userId);

        if ($hasActiveAssignment) {
            $user->roles()->syncWithoutDetaching([
                $role->id => [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                ],
            ]);
        } else {
            $user->roles()->detach($role->id);
        }
    }
}
