<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Domain\DTOs\SavePermissionDto;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use App\Shared\Support\SchemaTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RolePermissionManagementService
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function createPermission(SavePermissionDto $dto, ?string $actorUserId = null): Permission
    {
        return DB::transaction(function () use ($dto, $actorUserId): Permission {
            /** @var Permission $permission */
            $permission = Permission::query()->create([
                'name' => $dto->name,
                'module' => $dto->module,
                'description' => $dto->description,
            ]);

            $this->auditLogger->log(
                eventType: 'iam.permission.created',
                actorUserId: $actorUserId,
                metadata: [
                    'permission_id' => $permission->id,
                    'name' => $permission->name,
                    'module' => $permission->module,
                ],
            );

            return $permission;
        });
    }

    public function updatePermission(Permission $permission, SavePermissionDto $dto, ?string $actorUserId = null): Permission
    {
        return DB::transaction(function () use ($permission, $dto, $actorUserId): Permission {
            $permission->forceFill([
                'name' => $dto->name,
                'module' => $dto->module,
                'description' => $dto->description,
            ])->save();

            $this->auditLogger->log(
                eventType: 'iam.permission.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'permission_id' => $permission->id,
                    'name' => $permission->name,
                    'module' => $permission->module,
                ],
            );

            return $permission->refresh();
        });
    }

    /**
     * Sinkronisasi daftar permission milik Role secara atomik dengan menyertakan
     * `id` UUID dan `tenant_id` pada tabel pivot `master.role_permissions`.
     *
     * @param  list<string>  $permissionIds
     */
    public function syncRolePermissions(Role $role, array $permissionIds, ?string $actorUserId = null): Role
    {
        $desiredIds = array_values(array_unique(array_filter($permissionIds, static fn ($id): bool => is_string($id) && $id !== '')));

        return DB::transaction(function () use ($role, $desiredIds, $actorUserId): Role {
            $permissionsTable = SchemaTable::name('master.permissions');
            $currentIds = $role->permissions()->pluck($permissionsTable.'.id')->all();

            $toDetach = array_values(array_diff($currentIds, $desiredIds));
            $toAttach = array_values(array_diff($desiredIds, $currentIds));

            if ($toDetach !== []) {
                $role->permissions()->detach($toDetach);
            }

            if ($toAttach !== []) {
                $attachPayload = [];
                foreach ($toAttach as $permissionId) {
                    $attachPayload[$permissionId] = [
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $role->tenant_id,
                    ];
                }

                $role->permissions()->attach($attachPayload);
            }

            $this->auditLogger->log(
                eventType: 'iam.role_permissions.synced',
                actorUserId: $actorUserId,
                metadata: [
                    'role_id' => $role->id,
                    'role_code' => $role->code,
                    'attached_count' => count($toAttach),
                    'detached_count' => count($toDetach),
                    'total_permissions' => count($desiredIds),
                ],
            );

            return $role->load('permissions');
        });
    }
}
