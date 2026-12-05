<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Requests\StoreUserRequest;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class UserManagementController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService,
    ) {}

    public function index(): View
    {
        return view('iam::admin.users.index', [
            'users' => User::query()->with('roles')->orderBy('name')->paginate(20),
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $result = $this->userManagementService->createUser(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.users.index')
            ->with('status', sprintf('Akun %s berhasil dibuat.', $result['user']->username))
            ->with('provisioned_totp', [
                'username' => $result['user']->username,
                'secret' => $result['totp_secret'],
                'recovery_codes' => $result['recovery_codes'],
            ]);
    }

    public function resetTotp(Request $request, User $user): RedirectResponse
    {
        $result = $this->userManagementService->resetTotp($user, actorUserId: $request->user()?->id);

        return redirect()
            ->route('admin.iam.users.index')
            ->with('status', sprintf('TOTP Google Authenticator untuk %s telah direset.', $user->username))
            ->with('provisioned_totp', [
                'username' => $user->username,
                'secret' => $result['totp_secret'],
                'recovery_codes' => $result['recovery_codes'],
            ]);
    }
}
