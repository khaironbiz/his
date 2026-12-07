<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Requests\SwitchActiveRoleRequest;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Shared\Support\ActiveRoleContext;
use Illuminate\Http\RedirectResponse;

final class ActiveRoleController extends Controller
{
    public function switch(SwitchActiveRoleRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('roles');

        $targetRoleCode = $request->roleCode();

        /** @var Role|null $role */
        $role = $user->roles->first(
            static fn (Role $assignedRole): bool => $assignedRole->code === $targetRoleCode
        );

        if ($role === null) {
            abort(403, 'Anda tidak memiliki hak akses untuk beralih ke peran tersebut.');
        }

        ActiveRoleContext::set($request, $role->code);

        return redirect()
            ->to(ActiveRoleContext::landingUrlForRole($role->code))
            ->with('status', "Peran aktif beralih ke {$role->name}.");
    }
}
