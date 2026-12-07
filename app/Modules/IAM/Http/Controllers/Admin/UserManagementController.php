<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Requests\ResetUserPinRequest;
use App\Modules\IAM\Http\Requests\StoreUserRequest;
use App\Modules\IAM\Http\Requests\SyncUserRolesRequest;
use App\Modules\IAM\Http\Requests\UpdateUserRequest;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\UserManagementService;
use App\Modules\Master\Contracts\PractitionerLookupInterface;
use App\Shared\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class UserManagementController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService,
        private readonly LicenseService $licenseService,
        private readonly PractitionerLookupInterface $practitionerLookup,
    ) {}

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $selectedRoleId = is_string($request->query('role_id')) ? trim($request->query('role_id')) : '';
        $selectedStatus = is_string($request->query('status')) ? trim($request->query('status')) : '';

        $query = User::query()->with('roles');

        if ($search !== '') {
            $needle = '%'.strtolower($search).'%';
            $query->where(static function ($q) use ($needle): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(username) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
            });
        }

        if ($selectedRoleId !== '') {
            $query->whereHas('roles', static function ($q) use ($selectedRoleId): void {
                $q->whereKey($selectedRoleId);
            });
        }

        match ($selectedStatus) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            'locked' => $query->whereNotNull('locked_until')->where('locked_until', '>', now()),
            'totp_pending' => $query->where('is_active', true)->whereNull('totp_confirmed_at'),
            default => null,
        };

        $users = $query->orderByDesc('is_active')->orderBy('name')->paginate(20)->withQueryString();
        $roles = Role::query()->orderByDesc('is_system')->orderBy('name')->get();

        $userIds = $users->getCollection()->pluck('id')->filter()->values()->all();
        $practitionersByUserId = $this->practitionerLookup->mapByUserIds($userIds);

        $licenseStatus = $this->licenseService->currentStatus();
        $activeUsersCount = User::query()->where('is_active', true)->count();
        $inactiveUsersCount = User::query()->where('is_active', false)->count();
        $lockedUsersCount = User::query()->whereNotNull('locked_until')->where('locked_until', '>', now())->count();
        $totpPendingCount = User::query()->where('is_active', true)->whereNull('totp_confirmed_at')->count();

        $maxUsers = is_int($licenseStatus['max_users'] ?? null) ? $licenseStatus['max_users'] : null;
        $remainingSeats = $maxUsers !== null ? max(0, $maxUsers - $activeUsersCount) : null;

        return view('iam::admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'practitionersByUserId' => $practitionersByUserId,
            'filters' => [
                'q' => $search,
                'role_id' => $selectedRoleId,
                'status' => $selectedStatus,
            ],
            'stats' => [
                'active_users' => $activeUsersCount,
                'inactive_users' => $inactiveUsersCount,
                'locked_users' => $lockedUsersCount,
                'totp_pending' => $totpPendingCount,
                'max_users' => $maxUsers,
                'remaining_seats' => $remainingSeats,
                'quota_full' => $maxUsers !== null && $activeUsersCount >= $maxUsers,
            ],
        ]);
    }

    public function show(User $user): View
    {
        $user->load('roles');

        $roles = Role::query()->orderByDesc('is_system')->orderBy('name')->get();
        $practitionersByUserId = $this->practitionerLookup->mapByUserIds([$user->id]);

        return view('iam::admin.users.show', [
            'staff' => $user,
            'roles' => $roles,
            'linkedPractitioner' => $practitionersByUserId[$user->id] ?? null,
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

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $updated = $this->userManagementService->updateUser(
            $user,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.users.show', $updated)
            ->with('status', sprintf('Profil akun %s berhasil diperbarui.', $updated->username));
    }

    public function syncRoles(SyncUserRolesRequest $request, User $user): RedirectResponse
    {
        $updated = $this->userManagementService->syncUserRoles(
            $user,
            $request->roleIds(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.users.show', $updated)
            ->with('status', sprintf(
                'Role akun %s berhasil disinkronkan (%d role aktif).',
                $updated->username,
                $updated->roles->count(),
            ));
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $updated = $this->userManagementService->toggleActiveStatus(
            $user,
            actorUserId: $request->user()?->id,
        );

        $statusLabel = $updated->is_active ? 'diaktifkan kembali' : 'dinonaktifkan';

        return redirect()
            ->route('admin.iam.users.show', $updated)
            ->with('status', sprintf('Akun %s berhasil %s.', $updated->username, $statusLabel));
    }

    public function resetPin(ResetUserPinRequest $request, User $user): RedirectResponse
    {
        $updated = $this->userManagementService->resetPin(
            $user,
            $request->pin(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.users.show', $updated)
            ->with('status', sprintf('PIN untuk akun %s berhasil direset.', $updated->username));
    }

    public function unlock(Request $request, User $user): RedirectResponse
    {
        $updated = $this->userManagementService->unlockUser(
            $user,
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.iam.users.show', $updated)
            ->with('status', sprintf('Kunci akun %s berhasil dibuka tanpa mereset TOTP.', $updated->username));
    }

    public function resetTotp(Request $request, User $user): RedirectResponse
    {
        $result = $this->userManagementService->resetTotp($user, actorUserId: $request->user()?->id);

        return redirect()
            ->route('admin.iam.users.show', $user)
            ->with('status', sprintf('TOTP Google Authenticator untuk %s telah direset.', $user->username))
            ->with('provisioned_totp', [
                'username' => $user->username,
                'secret' => $result['totp_secret'],
                'recovery_codes' => $result['recovery_codes'],
            ]);
    }
}
