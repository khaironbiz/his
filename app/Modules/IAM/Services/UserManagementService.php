<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Domain\DTOs\CreateUserDto;
use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\User;
use App\Shared\Services\LicenseService;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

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

        $user = DB::transaction(function () use ($dto, $secret, $recoveryCodes): User {
            /** @var User $created */
            $created = User::query()->create([
                'name' => $dto->name,
                'email' => $dto->email,
                'username' => $dto->username,
                'pin_hash' => Hash::make($dto->pin),
                'totp_secret_encrypted' => Crypt::encryptString($secret),
                'recovery_codes_encrypted' => Crypt::encryptString(json_encode($recoveryCodes, JSON_THROW_ON_ERROR)),
                'is_active' => true,
            ]);

            $tenantId = TenantContext::id();
            $pivotData = [];
            foreach ($dto->roleIds as $roleId) {
                $pivotData[$roleId] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                ];
            }

            if ($pivotData !== []) {
                $created->roles()->attach($pivotData);
            }

            return $created->load('roles');
        });

        $this->licenseService->refreshAfterUserChange();

        $this->auditLogger->log(
            AuthEventType::USER_CREATED->value,
            actorUserId: $actorUserId,
            metadata: ['created_user_id' => $user->id, 'username' => $user->username],
        );

        return [
            'user' => $user,
            'totp_secret' => $secret,
            'recovery_codes' => $recoveryCodes,
        ];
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

        $targetUser->forceFill([
            'totp_secret_encrypted' => Crypt::encryptString($secret),
            'totp_confirmed_at' => null,
            'recovery_codes_encrypted' => Crypt::encryptString(json_encode($recoveryCodes, JSON_THROW_ON_ERROR)),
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
}
