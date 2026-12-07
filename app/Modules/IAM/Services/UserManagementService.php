<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Domain\DTOs\CreateUserDto;
use App\Modules\IAM\Domain\DTOs\UpdateUserDto;
use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\GlobalIdentity;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Shared\Services\LicenseService;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UserManagementService
{
    public function __construct(
        private readonly PinPolicyService $pinPolicy,
        private readonly TotpService $totpService,
        private readonly AuditEventLoggerInterface $auditLogger,
        private readonly LicenseService $licenseService,
    ) {}

    /**
     * Create a tenant-scoped hospital staff account with hashed PIN & encrypted TOTP secret.
     *
     * @return array{user: User, totp_secret: string, recovery_codes: array<int, string>}
     */
    public function createUser(CreateUserDto $dto, ?string $actorUserId = null): array
    {
        $this->licenseService->assertCanCreateUser();
        $this->pinPolicy->assertStrong($dto->pin);

        $secret = $this->totpService->generateSecret();
        $recoveryCodes = $this->totpService->generateRecoveryCodes();
        $normalizedEmail = mb_strtolower(trim($dto->email));

        $user = DB::transaction(function () use ($dto, $secret, $recoveryCodes, $normalizedEmail): User {
            /** @var GlobalIdentity|null $identity */
            $identity = GlobalIdentity::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->first();

            $pinHash = Hash::make($dto->pin);
            $encryptedSecret = Crypt::encryptString($secret);
            $encryptedRecovery = Crypt::encryptString(json_encode($recoveryCodes, JSON_THROW_ON_ERROR));

            if ($identity === null) {
                $identity = GlobalIdentity::query()->create([
                    'email' => $normalizedEmail,
                    'full_name' => $dto->name,
                    'pin_hash' => $pinHash,
                    'totp_secret_encrypted' => $encryptedSecret,
                    'recovery_codes_encrypted' => $encryptedRecovery,
                    'is_active' => true,
                ]);
            }

            /** @var User $created */
            $created = User::query()->create([
                'global_identity_id' => $identity->id,
                'name' => $dto->name,
                'email' => $dto->email,
                'username' => $dto->username,
                'pin_hash' => $identity->pin_hash,
                'totp_secret_encrypted' => $identity->totp_secret_encrypted ?? $encryptedSecret,
                'totp_confirmed_at' => $identity->totp_confirmed_at,
                'recovery_codes_encrypted' => $identity->recovery_codes_encrypted ?? $encryptedRecovery,
                'is_active' => true,
            ]);

            $tenantId = TenantContext::id();
            $pivotData = [];
            foreach (array_values(array_unique($dto->roleIds)) as $roleId) {
                $pivotData[$roleId] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                ];
            }

            if ($pivotData !== []) {
                $created->roles()->attach($pivotData);
            }

            return $created->load(['roles', 'globalIdentity']);
        });

        $this->licenseService->refreshAfterUserChange();

        $this->auditLogger->log(
            AuthEventType::USER_CREATED->value,
            actorUserId: $actorUserId,
            metadata: [
                'created_user_id' => $user->id,
                'username' => $user->username,
                'role_codes' => $user->roles->pluck('code')->values()->all(),
            ],
        );

        return [
            'user' => $user,
            'totp_secret' => $secret,
            'recovery_codes' => $recoveryCodes,
        ];
    }

    /**
     * Update a staff account's profile attributes (name, email, username).
     */
    public function updateUser(User $targetUser, UpdateUserDto $dto, ?string $actorUserId = null): User
    {
        $updated = DB::transaction(function () use ($targetUser, $dto, $actorUserId): User {
            $previous = [
                'name' => $targetUser->name,
                'email' => $targetUser->email,
                'username' => $targetUser->username,
            ];

            $targetUser->forceFill([
                'name' => $dto->name,
                'email' => $dto->email,
                'username' => $dto->username,
            ])->save();

            $this->auditLogger->log(
                AuthEventType::USER_UPDATED->value,
                actorUserId: $actorUserId,
                metadata: [
                    'target_user_id' => $targetUser->id,
                    'previous' => $previous,
                    'updated' => [
                        'name' => $targetUser->name,
                        'email' => $targetUser->email,
                        'username' => $targetUser->username,
                    ],
                ],
            );

            return $targetUser->refresh()->load('roles');
        });

        return $updated;
    }

    /**
     * Atomically synchronize a user's assigned roles in `master.user_roles`.
     * Enforces self-admin and last-active-admin safeguards.
     *
     * @param  list<string>  $roleIds
     */
    public function syncUserRoles(User $targetUser, array $roleIds, ?string $actorUserId = null): User
    {
        $desiredIds = array_values(array_unique(array_filter(
            $roleIds,
            static fn ($id): bool => is_string($id) && $id !== '',
        )));

        if ($desiredIds === []) {
            throw ValidationException::withMessages([
                'role_ids' => 'Minimal satu role akses wajib dipilih untuk akun staf.',
            ]);
        }

        $targetUser->loadMissing('roles');

        $desiredRoles = Role::query()
            ->whereIn('id', $desiredIds)
            ->get(['id', 'code', 'name']);

        if ($desiredRoles->count() !== count($desiredIds)) {
            throw ValidationException::withMessages([
                'role_ids' => 'Satu atau lebih role yang dipilih tidak valid untuk tenant ini.',
            ]);
        }

        $hadAdminRole = $targetUser->hasRole('admin');
        $willHaveAdminRole = $desiredRoles->contains('code', 'admin');

        if ($hadAdminRole && ! $willHaveAdminRole) {
            if ($actorUserId !== null && $actorUserId === $targetUser->id) {
                throw ValidationException::withMessages([
                    'role_ids' => 'Anda tidak dapat mencabut role Admin dari akun Anda sendiri.',
                ]);
            }

            if ($targetUser->is_active && $this->countOtherActiveAdmins($targetUser->id) === 0) {
                throw ValidationException::withMessages([
                    'role_ids' => 'Tidak dapat mencabut role Admin dari satu-satunya akun Admin aktif di rumah sakit ini.',
                ]);
            }
        }

        $updated = DB::transaction(function () use ($targetUser, $desiredIds, $desiredRoles, $actorUserId): User {
            $rolesTable = SchemaTable::name('master.roles');
            $currentRoleMap = $targetUser->roles()->pluck($rolesTable.'.code', $rolesTable.'.id')->all();
            $currentIds = array_keys($currentRoleMap);

            $toDetach = array_values(array_diff($currentIds, $desiredIds));
            $toAttach = array_values(array_diff($desiredIds, $currentIds));

            if ($toDetach !== []) {
                $targetUser->roles()->detach($toDetach);
            }

            if ($toAttach !== []) {
                $tenantId = $targetUser->tenant_id ?? TenantContext::id();
                $attachPayload = [];
                foreach ($toAttach as $roleId) {
                    $attachPayload[$roleId] = [
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                    ];
                }

                $targetUser->roles()->attach($attachPayload);
            }

            $desiredCodeMap = $desiredRoles->pluck('code', 'id')->all();
            $attachedCodes = array_values(array_map(
                static fn (string $id): string => (string) ($desiredCodeMap[$id] ?? $id),
                $toAttach,
            ));
            $detachedCodes = array_values(array_map(
                static fn (string $id): string => (string) ($currentRoleMap[$id] ?? $id),
                $toDetach,
            ));

            $this->auditLogger->log(
                AuthEventType::USER_ROLES_SYNCED->value,
                actorUserId: $actorUserId,
                metadata: [
                    'target_user_id' => $targetUser->id,
                    'username' => $targetUser->username,
                    'attached_role_codes' => $attachedCodes,
                    'detached_role_codes' => $detachedCodes,
                    'active_role_codes' => array_values($desiredCodeMap),
                ],
            );

            return $targetUser->refresh()->load('roles');
        });

        return $updated;
    }

    /**
     * Activate or deactivate a staff account (`is_active`), enforcing license seat quota
     * on activation and self/last-admin safeguards on deactivation.
     */
    public function toggleActiveStatus(User $targetUser, ?string $actorUserId = null): User
    {
        $targetUser->loadMissing('roles');
        $previousStatus = (bool) $targetUser->is_active;
        $nextStatus = ! $previousStatus;

        if (! $nextStatus) {
            if ($actorUserId !== null && $actorUserId === $targetUser->id) {
                throw ValidationException::withMessages([
                    'status' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
                ]);
            }

            if ($targetUser->hasRole('admin') && $this->countOtherActiveAdmins($targetUser->id) === 0) {
                throw ValidationException::withMessages([
                    'status' => 'Tidak dapat menonaktifkan satu-satunya akun Admin aktif di rumah sakit ini.',
                ]);
            }
        } else {
            $this->licenseService->assertCanCreateUser();
        }

        $updated = DB::transaction(function () use ($targetUser, $previousStatus, $nextStatus, $actorUserId): User {
            $targetUser->forceFill([
                'is_active' => $nextStatus,
            ])->save();

            $this->auditLogger->log(
                AuthEventType::USER_STATUS_CHANGED->value,
                actorUserId: $actorUserId,
                metadata: [
                    'target_user_id' => $targetUser->id,
                    'username' => $targetUser->username,
                    'previous_status' => $previousStatus,
                    'new_status' => $nextStatus,
                ],
            );

            return $targetUser->refresh()->load('roles');
        });

        $this->licenseService->refreshAfterUserChange();

        return $updated;
    }

    /**
     * Reset a staff account's PIN (enforces PinPolicyService) and clears any active lockout.
     */
    public function resetPin(User $targetUser, string $newPin, ?string $actorUserId = null): User
    {
        $this->pinPolicy->assertStrong($newPin, 'pin');

        return DB::transaction(function () use ($targetUser, $newPin, $actorUserId): User {
            $newHash = Hash::make($newPin);
            $targetUser->loadMissing('globalIdentity');

            $targetUser->forceFill([
                'pin_hash' => $newHash,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            $targetUser->globalIdentity?->forceFill([
                'pin_hash' => $newHash,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            $this->auditLogger->log(
                AuthEventType::USER_PIN_RESET->value,
                actorUserId: $actorUserId,
                metadata: [
                    'target_user_id' => $targetUser->id,
                    'username' => $targetUser->username,
                ],
            );

            return $targetUser->refresh();
        });
    }

    /**
     * Unlock a locked account without invalidating its existing Google Authenticator TOTP secret.
     */
    public function unlockUser(User $targetUser, ?string $actorUserId = null): User
    {
        return DB::transaction(function () use ($targetUser, $actorUserId): User {
            $targetUser->loadMissing('globalIdentity');

            $targetUser->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            $targetUser->globalIdentity?->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            $this->auditLogger->log(
                AuthEventType::USER_UNLOCKED->value,
                actorUserId: $actorUserId,
                metadata: [
                    'target_user_id' => $targetUser->id,
                    'username' => $targetUser->username,
                ],
            );

            return $targetUser->refresh();
        });
    }

    /**
     * Reset a user's Google Authenticator TOTP secret and unlock account (Admin action).
     *
     * @return array{totp_secret: string, recovery_codes: array<int, string>}
     */
    public function resetTotp(User $targetUser, ?string $actorUserId = null): array
    {
        $secret = $this->totpService->generateSecret();
        $recoveryCodes = $this->totpService->generateRecoveryCodes();
        $encryptedSecret = Crypt::encryptString($secret);
        $encryptedRecovery = Crypt::encryptString(json_encode($recoveryCodes, JSON_THROW_ON_ERROR));

        $targetUser->loadMissing('globalIdentity');

        $targetUser->forceFill([
            'totp_secret_encrypted' => $encryptedSecret,
            'totp_confirmed_at' => null,
            'recovery_codes_encrypted' => $encryptedRecovery,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $targetUser->globalIdentity?->forceFill([
            'totp_secret_encrypted' => $encryptedSecret,
            'totp_confirmed_at' => null,
            'recovery_codes_encrypted' => $encryptedRecovery,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $this->licenseService->refreshAfterUserChange();

        $this->auditLogger->log(
            AuthEventType::TOTP_RESET->value,
            actorUserId: $actorUserId,
            metadata: ['target_user_id' => $targetUser->id, 'username' => $targetUser->username],
        );

        return [
            'totp_secret' => $secret,
            'recovery_codes' => $recoveryCodes,
        ];
    }

    private function countOtherActiveAdmins(string $excludeUserId): int
    {
        return User::query()
            ->where('is_active', true)
            ->where('id', '!=', $excludeUserId)
            ->whereHas('roles', static function ($query): void {
                $query->where('code', 'admin');
            })
            ->count();
    }
}
