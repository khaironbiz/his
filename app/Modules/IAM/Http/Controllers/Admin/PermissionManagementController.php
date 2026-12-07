<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Requests\StorePermissionRequest;
use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Services\RolePermissionManagementService;
use Illuminate\Http\RedirectResponse;

final class PermissionManagementController extends Controller
{
    public function __construct(
        private readonly RolePermissionManagementService $service,
    ) {}

    public function store(StorePermissionRequest $request): RedirectResponse
    {
        $permission = $this->service->createPermission(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.roles.index', ['module' => $permission->module])
            ->with('status', sprintf('Permission `%s` berhasil ditambahkan.', $permission->name));
    }

    public function update(StorePermissionRequest $request, Permission $permission): RedirectResponse
    {
        $updated = $this->service->updatePermission(
            $permission,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.roles.index', ['module' => $updated->module])
            ->with('status', sprintf('Permission `%s` berhasil diperbarui.', $updated->name));
    }
}
