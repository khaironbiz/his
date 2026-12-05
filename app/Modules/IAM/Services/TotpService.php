<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * RFC 6238 TOTP implementation compatible with Google Authenticator.
 *
 * Uses HMAC-SHA1, 30-second period, 6-digit codes, constant-time comparison,
 * and Redis/Cache-backed anti-replay protection.
 */
final class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD_SECONDS = 30;

    private const CODE_DIGITS = 6;

    /**
     * Generate a cryptographically secure Base32 secret (160-bit default).
     */
    public function generateSecret(int $byteLength = 20): string
    {
        return $this->base32Encode(random_bytes($byteLength));
    }

    /**
     * Compute the 6-digit TOTP code for a given Base32 secret and Unix timestamp.
     */
    public function currentCode(string $secret, ?int $timestamp = null): string
    {
        $counter = intdiv($timestamp ?? time(), self::PERIOD_SECONDS);

        return $this->hotp($secret, $counter);
    }

    /**
     * Verify a 6-digit TOTP code within the allowed time window (±$window steps).
     */
    public function verifyCode(string $secret, string $code, ?int $window = null, ?int $timestamp = null): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $normalized)) {
            return false;
        }

        $allowedWindow = $window ?? (int) config('his.auth.totp_window', 1);
        $currentCounter = intdiv($timestamp ?? time(), self::PERIOD_SECONDS);

        for ($offset = -$allowedWindow; $offset <= $allowedWindow; $offset++) {
            $expected = $this->hotp($secret, $currentCounter + $offset);
            if (hash_equals($expected, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify a TOTP code and enforce one-time anti-replay protection in Cache/Redis.
     */
    public function consumeCode(string $userId, string $secret, string $code, ?int $timestamp = null): bool
    {
        $normalized = preg_replace('/\s+/', '', $code) ?? '';

        if (! $this->verifyCode($secret, $normalized, null, $timestamp)) {
            return false;
        }

        $ttl = (int) config('his.auth.totp_replay_ttl_seconds', 60);
        $replayKey = sprintf('totp_used:%s:%s', $userId, $normalized);

        // Cache::add returns false if the key already exists (replay attempt).
        return Cache::add($replayKey, true, now()->addSeconds($ttl));
    }

    /**
     * Build standard `otpauth://totp/...` provisioning URI for Google Authenticator QR codes.
     */
    public function provisioningUri(string $issuer, string $accountName, string $secret): string
    {
        $label = rawurlencode($issuer.':'.$accountName);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            rawurlencode($secret),
            rawurlencode($issuer),
            self::CODE_DIGITS,
            self::PERIOD_SECONDS,
        );
    }

    /**
     * Generate one-time recovery codes for lost authenticator devices.
     *
     * @return array<int, string>
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $codes[] = Str::upper(Str::random(4).'-'.Str::random(4));
        }

        return $codes;
    }

    private function hotp(string $secret, int $counter): string
    {
        $key = $this->base32Decode($secret);
        $binaryCounter = pack('N*', 0, $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;

        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $otp = $binary % (10 ** self::CODE_DIGITS);

        return str_pad((string) $otp, self::CODE_DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $data): string
    {
        $binary = '';
        foreach (str_split($data) as $char) {
            $binary .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($binary, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $encoded .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $encoded;
    }

    private function base32Decode(string $secret): string
    {
        $clean = strtoupper(rtrim(preg_replace('/\s+/', '', $secret) ?? '', '='));
        $binary = '';

        foreach (str_split($clean) as $char) {
            $pos = strpos(self::BASE32_ALPHABET, $char);
            if ($pos === false) {
                throw new InvalidArgumentException('Invalid Base32 character in TOTP secret.');
            }
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $output = '';
        foreach (str_split($binary, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr((int) bindec($byte));
            }
        }

        return $output;
    }
}
