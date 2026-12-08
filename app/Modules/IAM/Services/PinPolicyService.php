<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\Master\Contracts\TenantSettingsInterface;
use Illuminate\Validation\ValidationException;

/**
 * Enforces hospital PIN strength policy (min 6 digits, blocks trivial patterns).
 */
final class PinPolicyService
{
    /**
     * Common weak PIN patterns explicitly disallowed.
     *
     * @var array<int, string>
     */
    private const BLOCKED_PATTERNS = [
        '123456', '654321', '123123', '112233', '121212', '102030', '010203', '12345678',
    ];

    public function __construct(
        private readonly ?TenantSettingsInterface $tenantSettings = null,
    ) {}

    public function minLength(): int
    {
        $fallback = (int) config('his.auth.pin_min_length', 6);

        return $this->tenantSettings !== null
            ? max(6, min(12, $this->tenantSettings->getInt('security.pin_min_length', $fallback)))
            : max(6, min(12, $fallback));
    }

    public function isStrong(string $pin): bool
    {
        $minLength = $this->minLength();

        if (! preg_match('/^\d{'.$minLength.',12}$/', $pin)) {
            return false;
        }

        // Reject identical repeated digits (e.g. 000000, 111111)
        if (preg_match('/^(\d)\1+$/', $pin)) {
            return false;
        }

        // Reject strictly sequential ascending/descending digits
        if ($this->isSequential($pin)) {
            return false;
        }

        return ! in_array($pin, self::BLOCKED_PATTERNS, true);
    }

    /**
     * @throws ValidationException
     */
    public function assertStrong(string $pin, string $field = 'pin'): void
    {
        if (! $this->isStrong($pin)) {
            $minLength = $this->minLength();

            throw ValidationException::withMessages([
                $field => "PIN harus minimal {$minLength} digit angka dan tidak boleh menggunakan pola lemah (mis. 123456 atau angka berulang).",
            ]);
        }
    }

    private function isSequential(string $pin): bool
    {
        $digits = array_map('intval', str_split($pin));
        $asc = true;
        $desc = true;

        for ($i = 1, $count = count($digits); $i < $count; $i++) {
            if ($digits[$i] !== ($digits[$i - 1] + 1) % 10) {
                $asc = false;
            }
            if ($digits[$i] !== ($digits[$i - 1] + 9) % 10) {
                $desc = false;
            }
        }

        return $asc || $desc;
    }
}
