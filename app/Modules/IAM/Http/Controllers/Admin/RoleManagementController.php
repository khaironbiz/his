<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Requests\SyncRolePermissionsRequest;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Services\RolePermissionManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class RoleManagementController extends Controller
{
    public function __construct(
        private readonly RolePermissionManagementService $service,
    ) {}

    public function index(Request $request): View
    {
        $selectedModule = is_string($request->query('module')) ? trim($request->query('module')) : '';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $roles = Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get();

        $allPermissions = Permission::query()
            ->orderBy('module')
            ->orderBy('name')
            ->get();

        $modules = $allPermissions->pluck('module')->unique()->sort()->values();

        $filteredPermissions = $allPermissions->filter(static function (Permission $perm) use ($selectedModule, $search): bool {
            if ($selectedModule !== '' && $perm->module !== $selectedModule) {
                return false;
            }

            if ($search !== '') {
                $needle = strtolower($search);
                $haystack = strtolower($perm->name.' '.$perm->module.' '.($perm->description ?? ''));

                return str_contains($haystack, $needle);
            }

            return true;
        })->values();

        $permissionRoleCounts = [];
        foreach ($roles as $role) {
            foreach ($role->permissions as $perm) {
                $permissionRoleCounts[$perm->id] = ($permissionRoleCounts[$perm->id] ?? 0) + 1;
            }
        }

        return view('iam::admin.roles.index', [
            'roles' => $roles,
            'allPermissionsGrouped' => $allPermissions->groupBy('module'),
            'permissions' => $filteredPermissions,
            'modules' => $modules,
            'selectedModule' => $selectedModule,
            'search' => $search,
            'permissionRoleCounts' => $permissionRoleCounts,
            'stats' => [
                'total_roles' => $roles->count(),
                'total_permissions' => $allPermissions->count(),
                'total_modules' => $modules->count(),
                'total_assignments' => $roles->sum(static fn (Role $role): int => $role->permissions->count()),
            ],
        ]);
    }

    public function syncPermissions(SyncRolePermissionsRequest $request, Role $role): RedirectResponse
    {
        $updated = $this->service->syncRolePermissions(
            $role,
            $request->permissionIds(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.roles.index')
            ->with('status', sprintf(
                'Hak akses role %s berhasil disinkronkan (%d permission aktif).',
                $updated->name,
                $updated->permissions->count(),
            ));
    }
}
