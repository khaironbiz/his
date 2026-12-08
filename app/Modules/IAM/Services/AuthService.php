<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Domain\DTOs\LoginDto;
use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Contracts\TenantSettingsInterface;
use App\Shared\Services\LicenseService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Handles 3-credential hospital authentication:
 *   `username` (tenant-scoped) + hashed `PIN` + Google Authenticator `TOTP`.
 *
 * Security invariants:
 * - Generic error message on any failure (never distinguishes PIN vs OTP).
 * - Automatic lockout after `max_failed_attempts` consecutive failures.
 * - Anti-replay OTP consumption via TotpService.
 * - Append-only audit logging to `audit.audit_events`.
 */
final class AuthService
{
    public const GENERIC_ERROR_MESSAGE = 'Username, PIN, atau OTP tidak valid.';

    public function __construct(
        private readonly TotpService $totpService,
        private readonly AuditEventLoggerInterface $auditLogger,
        private readonly LicenseService $licenseService,
        private readonly TenantSettingsInterface $tenantSettings,
    ) {}

    /**
     * @throws ValidationException
     */
    public function attemptLogin(LoginDto $dto): User
    {
        if ($this->licenseService->isExpired()) {
            $this->auditLogger->log(
                AuthEventType::LOGIN_FAILED->value,
                metadata: ['username' => $dto->username, 'reason' => 'license_expired'],
                ipAddress: $dto->ipAddress,
            );

            $this->licenseService->assertLicenseNotExpiredForLogin();
        }

        /** @var User|null $user */
        $user = User::query()
            ->with(['roles.permissions', 'globalIdentity'])
            ->where('username', $dto->username)
            ->first();

        if ($user === null || ! $user->is_active || ($user->globalIdentity !== null && ! $user->globalIdentity->is_active)) {
            $this->auditLogger->log(
                AuthEventType::LOGIN_FAILED->value,
                metadata: ['username' => $dto->username, 'reason' => 'unknown_or_inactive'],
                ipAddress: $dto->ipAddress,
            );

            $this->fail();
        }

        if ($user->isEffectivelyLocked()) {
            $this->auditLogger->log(
                AuthEventType::LOGIN_FAILED->value,
                actorUserId: $user->id,
                metadata: ['username' => $dto->username, 'reason' => 'account_locked'],
                ipAddress: $dto->ipAddress,
            );

            throw ValidationException::withMessages([
                'username' => 'Akun terkunci sementara karena terlalu banyak percobaan gagal. Hubungi Admin RS atau coba beberapa saat lagi.',
            ]);
        }

        $pinValid = Hash::check($dto->pin, $user->effectivePinHash());
        $otpValid = $this->verifyUserOtp($user, $dto->otp);

        if (! $pinValid || ! $otpValid) {
            $this->recordFailure($user, $dto->ipAddress, $pinValid ? 'invalid_otp' : 'invalid_pin');
            $this->fail();
        }

        $now = now();
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => $now,
        ])->save();

        if ($user->globalIdentity !== null) {
            $user->globalIdentity->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => null,
                'last_login_at' => $now,
            ])->save();
        }

        $this->auditLogger->log(
            AuthEventType::LOGIN_SUCCESS->value,
            actorUserId: $user->id,
            metadata: ['username' => $user->username],
            ipAddress: $dto->ipAddress,
        );

        return $user;
    }

    /**
     * Verify an Admin RS account's 3 credentials (username + PIN + TOTP) solely for
     * emergency license renewal when `valid_to` has expired (does NOT open a login session).
     *
     * @throws ValidationException
     */
    public function verifyAdminCredentialsForLicenseRecovery(LoginDto $dto): User
    {
        /** @var User|null $user */
        $user = User::query()
            ->with(['roles', 'globalIdentity'])
            ->where('username', $dto->username)
            ->first();

        if ($user === null || ! $user->is_active || ($user->globalIdentity !== null && ! $user->globalIdentity->is_active) || ! $user->hasRole('admin')) {
            $this->auditLogger->log(
                AuthEventType::LOGIN_FAILED->value,
                actorUserId: $user?->id,
                metadata: ['username' => $dto->username, 'reason' => 'license_recovery_not_admin'],
                ipAddress: $dto->ipAddress,
            );

            $this->fail();
        }

        if ($user->isEffectivelyLocked()) {
            throw ValidationException::withMessages([
                'username' => 'Akun Admin terkunci sementara. Coba beberapa saat lagi.',
            ]);
        }

        $pinValid = Hash::check($dto->pin, $user->effectivePinHash());
        $otpValid = $this->verifyUserOtp($user, $dto->otp);

        if (! $pinValid || ! $otpValid) {
            $this->recordFailure($user, $dto->ipAddress, 'license_recovery_invalid_credentials');
            $this->fail();
        }

        return $user;
    }

    public function recordLogout(User $user, ?string $ipAddress = null, bool $idleTimeout = false): void
    {
        $this->auditLogger->log(
            $idleTimeout ? AuthEventType::IDLE_TIMEOUT->value : AuthEventType::LOGOUT->value,
            actorUserId: $user->id,
            metadata: ['username' => $user->username],
            ipAddress: $ipAddress,
        );
    }

    private function verifyUserOtp(User $user, string $otp): bool
    {
        $encryptedSecret = $user->effectiveTotpSecretEncrypted();

        if (empty($encryptedSecret)) {
            return false;
        }

        $secret = Crypt::decryptString($encryptedSecret);

        return $this->totpService->consumeCode($user->totpThrottleKey(), $secret, $otp);
    }

    private function recordFailure(User $user, ?string $ipAddress, string $reason): void
    {
        $attempts = $user->failed_login_attempts + 1;
        $maxAttempts = $this->tenantSettings->getInt(
            'security.max_failed_attempts',
            (int) config('his.auth.max_failed_attempts', 5),
        );
        $lockoutMinutes = $this->tenantSettings->getInt(
            'security.lockout_minutes',
            (int) config('his.auth.lockout_minutes', 15),
        );

        $isNowLocked = $attempts >= $maxAttempts;
        $lockedUntil = $isNowLocked ? now()->addMinutes($lockoutMinutes) : $user->locked_until;

        $user->forceFill([
            'failed_login_attempts' => $attempts,
            'locked_until' => $lockedUntil,
        ])->save();

        if ($user->globalIdentity !== null) {
            $globalAttempts = $user->globalIdentity->failed_login_attempts + 1;
            $globalLocked = $globalAttempts >= $maxAttempts;
            $user->globalIdentity->forceFill([
                'failed_login_attempts' => $globalAttempts,
                'locked_until' => $globalLocked ? now()->addMinutes($lockoutMinutes) : $user->globalIdentity->locked_until,
            ])->save();
        }

        $this->auditLogger->log(
            $isNowLocked ? AuthEventType::ACCOUNT_LOCKED->value : AuthEventType::LOGIN_FAILED->value,
            actorUserId: $user->id,
            metadata: ['username' => $user->username, 'attempts' => $attempts, 'reason' => $reason],
            ipAddress: $ipAddress,
        );
    }

    /**
     * @throws ValidationException
     */
    private function fail(): never
    {
        throw ValidationException::withMessages([
            'username' => self::GENERIC_ERROR_MESSAGE,
        ]);
    }
}
