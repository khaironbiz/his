<?php

declare(strict_types=1);

namespace App\Shared\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TenantSetting;
use App\Shared\Jobs\RefreshTenantLicenseJob;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response as HttpClientResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cryptographic Ed25519 + Online (`yankep.or.id/api/licences`) license verification,
 * 24-hour Redis caching, hourly background sync, and active-user seat quota service.
 *
 * License Key format (offline-capable signed key):
 *   `YNKP-<base64url(json_payload)>.<base64url(ed25519_detached_signature)>`
 */
final class LicenseService
{
    public const SETTING_KEY = 'license.active';

    public const KEY_PREFIX = 'YNKP-';

    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * Deterministic instance fingerprint sent on every heartbeat to detect unauthorized cloning.
     */
    public function instanceFingerprint(): string
    {
        $configured = config('license.instance_id');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        $seed = implode('|', [
            (string) config('app.key'),
            (string) config('app.url'),
            (string) gethostname(),
        ]);

        return 'his-'.substr(hash('sha256', $seed), 0, 24);
    }

    /**
     * Build the Redis cache key for a tenant's license state.
     */
    public function cacheKey(?string $tenantId = null): string
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id() ?? 'global';

        return "his:license:state:{$resolvedTenantId}";
    }

    /**
     * Count active users eligible under the license for the given tenant.
     */
    public function countActiveUsers(?string $tenantId = null): int
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        if ($resolvedTenantId === null) {
            return 0;
        }

        return (int) DB::table(SchemaTable::name('master.users'))
            ->where('tenant_id', $resolvedTenantId)
            ->where('is_active', true)
            ->count();
    }

    /**
     * Verify whether a server-to-server API key is authorized to read license usage metrics
     * from `yankep.or.id` (strictly checks dedicated `YANKEP_API_KEY`, never accepts raw License Key).
     */
    public function isAuthorizedTelemetryToken(?string $token): bool
    {
        if ($token === null || trim($token) === '') {
            return false;
        }

        $apiKey = config('license.api_key');

        return is_string($apiKey) && $apiKey !== '' && hash_equals($apiKey, trim($token));
    }

    /**
     * Return privacy-safe (zero PII) current user counts & role breakdown for yankep.or.id telemetry.
     *
     * @return array{
     *     tenant_code: ?string,
     *     tenant_name: ?string,
     *     license_valid: bool,
     *     edition: ?string,
     *     active_users: int,
     *     inactive_users: int,
     *     total_users: int,
     *     max_users: ?int,
     *     remaining_seats: ?int,
     *     over_quota: bool,
     *     roles_breakdown: array<string, int>,
     *     synced_at: ?string,
     *     expires_cache_at: ?string,
     *     checked_at: string
     * }
     */
    public function currentUsersSummary(?string $tenantId = null, bool $fresh = false): array
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $tenant = TenantContext::tenant() ?? ($resolvedTenantId !== null ? Tenant::query()->find($resolvedTenantId) : null);

        $status = $fresh
            ? $this->refreshAfterUserChange($resolvedTenantId)
            : $this->currentStatus($resolvedTenantId);

        $usersTable = SchemaTable::name('master.users');
        $userRolesTable = SchemaTable::name('master.user_roles');
        $rolesTable = SchemaTable::name('master.roles');

        $inactiveUsers = $resolvedTenantId !== null
            ? (int) DB::table($usersTable)
                ->where('tenant_id', $resolvedTenantId)
                ->where('is_active', false)
                ->count()
            : 0;

        $rolesBreakdown = [];
        if ($resolvedTenantId !== null) {
            $rows = DB::table($usersTable.' as u')
                ->join($userRolesTable.' as ur', 'ur.user_id', '=', 'u.id')
                ->join($rolesTable.' as r', 'r.id', '=', 'ur.role_id')
                ->where('u.tenant_id', $resolvedTenantId)
                ->where('u.is_active', true)
                ->groupBy('r.code')
                ->selectRaw('r.code as role_code, COUNT(DISTINCT u.id) as total')
                ->get();

            foreach ($rows as $row) {
                $rolesBreakdown[(string) $row->role_code] = (int) $row->total;
            }
            ksort($rolesBreakdown);
        }

        $activeUsers = $status['active_users'];

        return [
            'license' => $status['license'] ?? $status['key_preview'] ?? null,
            'tenant_code' => $tenant?->code,
            'tenant_name' => $tenant?->name,
            'max_user' => $status['max_users'],
            'current_user' => $activeUsers,
            'valid_to' => $status['valid_to'] ?? null,
            'days_remaining' => $status['days_remaining'] ?? null,
            'expiring_soon' => (bool) ($status['expiring_soon'] ?? false),
            'instance_id' => $this->instanceFingerprint(),
            'license_valid' => $status['valid'],
            'expired' => (bool) ($status['expired'] ?? false),
            'edition' => is_array($status['payload']) && isset($status['payload']['edition']) ? (string) $status['payload']['edition'] : null,
            'active_users' => $activeUsers,
            'inactive_users' => $inactiveUsers,
            'total_users' => $activeUsers + $inactiveUsers,
            'max_users' => $status['max_users'],
            'remaining_seats' => $status['remaining_seats'],
            'over_quota' => $status['over_quota'],
            'roles_breakdown' => $rolesBreakdown,
            'synced_at' => $status['synced_at'],
            'expires_cache_at' => $status['expires_cache_at'],
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Verify a raw license key against the official Ed25519 public key or yankep.or.id API.
     *
     * @return array{valid: bool, reason: ?string, payload: ?array<string, mixed>, network_error?: bool}
     */
    public function verifyKey(
        string $rawKey,
        ?string $expectedTenantCode = null,
        bool $forceOnline = false,
        ?int $activeUsersCount = null,
    ): array {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return ['valid' => false, 'reason' => 'License Key wajib diisi.', 'payload' => null];
        }

        $mode = (string) config('license.verify_mode', 'auto');
        $hasPublicKey = (string) config('license.public_key', '') !== '';
        $isSignedOfflineKey = str_starts_with($trimmed, self::KEY_PREFIX) && $hasPublicKey;

        if ($mode === 'offline' || ($mode === 'auto' && $isSignedOfflineKey && ! $forceOnline)) {
            return $this->verifyEd25519Offline($trimmed, $expectedTenantCode);
        }

        return $this->verifyOnline($trimmed, $expectedTenantCode, $activeUsersCount);
    }

    /**
     * Verify a license key online against `https://yankep.or.id/api/licences`.
     *
     * @return array{valid: bool, reason: ?string, payload: ?array<string, mixed>, network_error?: bool}
     */
    public function verifyOnline(
        string $rawKey,
        ?string $expectedTenantCode = null,
        ?int $activeUsersCount = null,
    ): array {
        $tenantCode = $expectedTenantCode ?? TenantContext::tenant()?->code;
        $endpoint = (string) config('license.verify_endpoint', 'https://yankep.or.id/api/licences');
        $timeout = (int) config('license.online_timeout_seconds', 5);

        $requestBody = [
            'license_key' => $rawKey,
            'tenant_code' => $tenantCode,
            'domain' => app()->runningInConsole() ? parse_url((string) config('app.url'), PHP_URL_HOST) : request()?->getHost(),
            'instance_id' => $this->instanceFingerprint(),
        ];

        if ($activeUsersCount !== null) {
            $requestBody['active_users_count'] = $activeUsersCount;
        }

        $apiKey = config('license.api_key');

        try {
            $http = Http::acceptJson()->timeout($timeout);

            if (is_string($apiKey) && trim($apiKey) !== '') {
                $http = $http->withHeaders([
                    'X-API-KEY' => trim($apiKey),
                ]);
            }

            $response = $http->post($endpoint, $requestBody);
        } catch (Throwable) {
            return [
                'valid' => false,
                'reason' => "Gagal menghubungi server lisensi {$endpoint}. Periksa koneksi internet Anda.",
                'payload' => null,
                'network_error' => true,
            ];
        }

        if ($response->serverError()) {
            return [
                'valid' => false,
                'reason' => "Server lisensi {$endpoint} sedang mengalami gangguan ({$response->status()}).",
                'payload' => null,
                'network_error' => true,
            ];
        }

        $signatureError = $this->verifyOnlineResponseSignature($response);
        if ($signatureError !== null) {
            return [
                'valid' => false,
                'expired' => false,
                'reason' => $signatureError,
                'payload' => null,
                'network_error' => false,
            ];
        }

        $json = $response->json();
        $explicitlyInvalid = is_array($json)
            && (
                (array_key_exists('valid', $json) && $json['valid'] === false)
                || (isset($json['status']) && in_array($json['status'], ['invalid', 'revoked', 'expired', 'inactive'], true))
            );

        $rawPayload = is_array($json)
            ? (is_array($json['data'] ?? null) ? $json['data'] : $json)
            : null;

        $hasLicenseFields = is_array($rawPayload) && (
            isset($rawPayload['license'])
            || isset($rawPayload['lisence'])
            || isset($rawPayload['license_id'])
            || isset($rawPayload['valid_to'])
            || isset($rawPayload['expires_at'])
            || ($json['valid'] ?? false) === true
            || ($json['status'] ?? null) === 'active'
        );

        if (! $response->successful() || ! is_array($rawPayload) || $explicitlyInvalid || ! $hasLicenseFields) {
            $message = is_array($json) && ! empty($json['message'])
                ? (string) $json['message']
                : 'License Key ditolak oleh server resmi yankep.or.id.';

            return [
                'valid' => false,
                'expired' => false,
                'reason' => $message,
                'payload' => null,
                'network_error' => false,
            ];
        }

        $payload = $this->normalizePayload($rawPayload, $rawKey, $activeUsersCount);

        $licensedTenant = $payload['tenant_code'];
        if ($tenantCode !== null && $licensedTenant !== null && $licensedTenant !== '*' && $licensedTenant !== $tenantCode) {
            return [
                'valid' => false,
                'expired' => false,
                'reason' => "License Key ini terdaftar untuk RS ({$licensedTenant}), bukan {$tenantCode}.",
                'payload' => $payload,
                'network_error' => false,
            ];
        }

        if ($this->isDateExpired($payload['valid_to'])) {
            return [
                'valid' => false,
                'expired' => true,
                'reason' => "Lisensi telah kedaluwarsa (valid to: {$payload['valid_to']}). Silakan perpanjang di yankep.or.id.",
                'payload' => $payload,
                'network_error' => false,
            ];
        }

        return [
            'valid' => true,
            'expired' => false,
            'reason' => null,
            'payload' => $payload,
            'network_error' => false,
        ];
    }

    /**
     * Offline cryptographic verification for Ed25519-signed `YNKP-<payload>.<sig>` keys.
     *
     * @return array{valid: bool, reason: ?string, payload: ?array<string, mixed>}
     */
    private function verifyEd25519Offline(string $trimmed, ?string $expectedTenantCode = null): array
    {
        if (! str_starts_with($trimmed, self::KEY_PREFIX)) {
            return ['valid' => false, 'reason' => 'Format License Key tidak valid (harus diawali YNKP-).', 'payload' => null];
        }

        $body = substr($trimmed, strlen(self::KEY_PREFIX));
        $parts = explode('.', $body, 2);
        if (count($parts) !== 2) {
            return ['valid' => false, 'reason' => 'Struktur License Key tidak lengkap.', 'payload' => null];
        }

        [$encodedPayload, $encodedSig] = $parts;
        $rawPayload = $this->base64UrlDecode($encodedPayload);
        $rawSignature = $this->base64UrlDecode($encodedSig);

        $publicKeyB64 = (string) config('license.public_key', '');
        $publicKey = base64_decode($publicKeyB64, true);

        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return ['valid' => false, 'reason' => 'Public key lisensi yankep.or.id belum dikonfigurasi.', 'payload' => null];
        }

        if ($rawPayload === false || $rawSignature === false || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return ['valid' => false, 'reason' => 'Signature License Key tidak valid.', 'payload' => null];
        }

        if (! sodium_crypto_sign_verify_detached($rawSignature, $rawPayload, $publicKey)) {
            return ['valid' => false, 'reason' => 'Tanda tangan kriptografi License Key tidak sah atau telah dimodifikasi.', 'payload' => null];
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            return ['valid' => false, 'reason' => 'Payload License Key rusak.', 'payload' => null];
        }

        $payload = $this->normalizePayload($payload, $trimmed, null);

        if (($payload['issuer'] ?? null) !== config('license.issuer', 'https://yankep.or.id')) {
            return ['valid' => false, 'expired' => false, 'reason' => 'Penerbit lisensi bukan yankep.or.id.', 'payload' => null];
        }

        $tenantCode = $expectedTenantCode ?? TenantContext::tenant()?->code;
        $licensedTenant = $payload['tenant_code'] ?? null;
        if ($tenantCode !== null && $licensedTenant !== null && $licensedTenant !== '*' && $licensedTenant !== $tenantCode) {
            return ['valid' => false, 'expired' => false, 'reason' => "License Key ini terdaftar untuk RS ({$licensedTenant}), bukan {$tenantCode}.", 'payload' => $payload];
        }

        if ($this->isDateExpired($payload['valid_to'] ?? null)) {
            return ['valid' => false, 'expired' => true, 'reason' => "License Key telah kedaluwarsa (valid to: {$payload['valid_to']}). Silakan perpanjang di yankep.or.id.", 'payload' => $payload];
        }

        return ['valid' => true, 'expired' => false, 'reason' => null, 'payload' => $payload];
    }

    /**
     * Retrieve the active license state for the current tenant from Redis (24h TTL).
     * Automatically warms the Redis cache on a cold miss.
     *
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     payload: ?array<string, mixed>,
     *     key_preview: ?string,
     *     active_users: int,
     *     max_users: ?int,
     *     remaining_seats: ?int,
     *     over_quota: bool,
     *     synced_at: ?string,
     *     expires_cache_at: ?string,
     *     sync_error: ?string
     * }
     */
    public function currentStatus(?string $tenantId = null): array
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $cacheKey = $this->cacheKey($resolvedTenantId);

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && array_key_exists('valid', $cached)) {
            // Dynamically enforce valid_to expiration even while cached for 24h in Redis
            $validTo = is_string($cached['valid_to'] ?? null)
                ? $cached['valid_to']
                : (is_string($cached['payload']['valid_to'] ?? null) ? $cached['payload']['valid_to'] : null);

            if ($this->isDateExpired($validTo)) {
                $cached['valid'] = false;
                $cached['expired'] = true;
                $cached['days_remaining'] = 0;
                $cached['expiring_soon'] = false;
                $cached['reason'] = "Lisensi telah kedaluwarsa (valid to: {$validTo}). Silakan perpanjang di yankep.or.id.";
            } else {
                $daysRemaining = $this->computeDaysRemaining($validTo);
                $cached['days_remaining'] = $daysRemaining;
                $cached['expiring_soon'] = $daysRemaining !== null
                    && $daysRemaining <= max(1, (int) config('license.warning_days', 14));
            }

            return $cached;
        }

        return $this->refreshTenantLicense($resolvedTenantId, forceOnline: false);
    }

    /**
     * Check whether the active tenant's license has an expired `valid_to` date.
     */
    public function isExpired(?string $tenantId = null): bool
    {
        $status = $this->currentStatus($tenantId);

        return ($status['expired'] ?? false) === true;
    }

    /**
     * Block user login when the tenant's license `valid_to` has expired.
     *
     * @throws ValidationException
     */
    public function assertLicenseNotExpiredForLogin(?string $tenantId = null): void
    {
        $status = $this->currentStatus($tenantId);

        if (($status['expired'] ?? false) === true) {
            $validTo = $status['valid_to'] ?? '-';

            throw ValidationException::withMessages([
                'username' => "Lisensi rumah sakit telah kedaluwarsa (valid to: {$validTo}). User tidak dapat login. Silakan perpanjang lisensi resmi di yankep.or.id.",
            ]);
        }
    }

    /**
     * Re-verify the tenant's license, recount active users, and store the result in Redis for 24 hours.
     *
     * Called hourly by `RefreshTenantLicenseJob`, on license activation, and on cold cache miss.
     * Preserves an active 24h cached license (grace period) if an online refresh hits a transient network error.
     *
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     payload: ?array<string, mixed>,
     *     key_preview: ?string,
     *     active_users: int,
     *     max_users: ?int,
     *     remaining_seats: ?int,
     *     over_quota: bool,
     *     synced_at: ?string,
     *     expires_cache_at: ?string,
     *     sync_error: ?string
     * }
     */
    public function refreshTenantLicense(?string $tenantId = null, bool $forceOnline = false): array
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $tenantCode = $this->resolveTenantCode($resolvedTenantId);
        $cacheKey = $this->cacheKey($resolvedTenantId);
        $ttlHours = max(1, (int) config('license.cache_ttl_hours', 24));
        $activeUsers = $this->countActiveUsers($resolvedTenantId);
        $storedKey = $this->resolveStoredKey($resolvedTenantId);

        if ($storedKey === null || $storedKey === '') {
            $state = $this->buildState(
                valid: false,
                reason: 'Aplikasi belum diaktivasi. Dapatkan License Key resmi dengan mendaftar di yankep.or.id.',
                payload: null,
                keyPreview: null,
                activeUsers: $activeUsers,
                ttlHours: $ttlHours,
                syncError: null,
            );
            Cache::put($cacheKey, $state, now()->addHours($ttlHours));

            return $state;
        }

        $keyPreview = $this->formatKeyPreview($storedKey);
        $shouldForceOnline = $forceOnline && ! $this->shouldUseOfflineVerification($storedKey);
        $result = $this->verifyKey($storedKey, $tenantCode, $shouldForceOnline, $activeUsers);

        // Grace period: if online server is temporarily unreachable, keep valid cached license until 24h TTL expires
        if (! $result['valid'] && ($result['network_error'] ?? false) === true) {
            /** @var array<string, mixed>|null $existing */
            $existing = Cache::get($cacheKey);
            if (is_array($existing) && ($existing['valid'] ?? false) === true && ! $this->isPayloadExpired($existing['payload'] ?? null)) {
                $existingPayload = is_array($existing['payload'] ?? null) ? $existing['payload'] : null;
                $graceState = $this->buildState(
                    valid: true,
                    reason: null,
                    payload: $existingPayload,
                    keyPreview: $keyPreview,
                    activeUsers: $activeUsers,
                    ttlHours: $ttlHours,
                    syncError: $result['reason'],
                    syncedAt: is_string($existing['synced_at'] ?? null) ? $existing['synced_at'] : now()->toIso8601String(),
                    expiresCacheAt: is_string($existing['expires_cache_at'] ?? null) ? $existing['expires_cache_at'] : now()->addHours($ttlHours)->toIso8601String(),
                );

                // Keep remaining grace period (do not extend indefinitely on network outage)
                $graceUntil = CarbonImmutable::parse((string) $graceState['expires_cache_at']);
                if ($graceUntil->isFuture()) {
                    Cache::put($cacheKey, $graceState, $graceUntil);

                    return $graceState;
                }
            }
        }

        $state = $this->buildState(
            valid: $result['valid'],
            reason: $result['reason'],
            payload: $result['payload'],
            keyPreview: $keyPreview,
            activeUsers: $activeUsers,
            ttlHours: $ttlHours,
            syncError: null,
        );

        Cache::put($cacheKey, $state, now()->addHours($ttlHours));

        return $state;
    }

    /**
     * Immediately refresh the Redis license state when a user is created, activated, or deactivated.
     * Also queues a background online sync if the tenant uses online verification so yankep.or.id stays in sync.
     */
    public function refreshAfterUserChange(?string $tenantId = null): array
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $cacheKey = $this->cacheKey($resolvedTenantId);
        $ttlHours = max(1, (int) config('license.cache_ttl_hours', 24));
        $activeUsers = $this->countActiveUsers($resolvedTenantId);

        /** @var array<string, mixed>|null $existing */
        $existing = Cache::get($cacheKey);

        if (is_array($existing) && array_key_exists('valid', $existing)) {
            $payload = is_array($existing['payload'] ?? null) ? $existing['payload'] : null;
            $updated = $this->buildState(
                valid: (bool) $existing['valid'],
                reason: is_string($existing['reason'] ?? null) ? $existing['reason'] : null,
                payload: $payload,
                keyPreview: is_string($existing['key_preview'] ?? null) ? $existing['key_preview'] : null,
                activeUsers: $activeUsers,
                ttlHours: $ttlHours,
                syncError: is_string($existing['sync_error'] ?? null) ? $existing['sync_error'] : null,
            );

            Cache::put($cacheKey, $updated, now()->addHours($ttlHours));

            // If tenant uses online verification, notify yankep.or.id asynchronously in the background
            $storedKey = $this->resolveStoredKey($resolvedTenantId);
            if ($resolvedTenantId !== null && $storedKey !== null && ! $this->shouldUseOfflineVerification($storedKey)) {
                RefreshTenantLicenseJob::dispatch($resolvedTenantId);
            }

            return $updated;
        }

        return $this->refreshTenantLicense($resolvedTenantId, forceOnline: false);
    }

    /**
     * Ensure the tenant has remaining user seats under its active license before creating a new user.
     *
     * @throws ValidationException
     */
    public function assertCanCreateUser(?string $tenantId = null): void
    {
        $status = $this->currentStatus($tenantId);

        if (! $status['valid'] || $status['max_users'] === null) {
            return;
        }

        $maxUsers = $status['max_users'];
        $activeUsers = $status['active_users'];

        if ($activeUsers >= $maxUsers) {
            throw ValidationException::withMessages([
                'username' => "Kuota user lisensi sudah penuh ({$activeUsers}/{$maxUsers} user aktif). Silakan upgrade lisensi resmi di yankep.or.id.",
            ]);
        }
    }

    /**
     * Validate and store an official license key for the active tenant, then refresh Redis (24h TTL).
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function activate(string $rawKey, ?string $actorUserId = null): array
    {
        $tenantId = TenantContext::id();
        $activeUsers = $this->countActiveUsers($tenantId);
        $verification = $this->verifyKey($rawKey, activeUsersCount: $activeUsers);

        if (! $verification['valid']) {
            throw ValidationException::withMessages([
                'license_key' => (string) $verification['reason'],
            ]);
        }

        TenantSetting::query()->updateOrCreate(
            ['key' => self::SETTING_KEY],
            [
                'group' => 'system',
                'is_encrypted' => false,
                'updated_by' => $actorUserId,
                'value' => [
                    'license_key' => trim($rawKey),
                    'payload' => $verification['payload'],
                    'activated_at' => now()->toIso8601String(),
                    'activated_by' => $actorUserId,
                ],
            ],
        );

        // Immediately write the verified license + user quota state to Redis (24h TTL)
        $ttlHours = max(1, (int) config('license.cache_ttl_hours', 24));
        $state = $this->buildState(
            valid: true,
            reason: null,
            payload: $verification['payload'],
            keyPreview: $this->formatKeyPreview(trim($rawKey)),
            activeUsers: $activeUsers,
            ttlHours: $ttlHours,
            syncError: null,
        );
        Cache::put($this->cacheKey($tenantId), $state, now()->addHours($ttlHours));

        $this->auditLogger->log(
            eventType: 'license.activated',
            actorUserId: $actorUserId,
            metadata: [
                'license_id' => $verification['payload']['license_id'] ?? null,
                'edition' => $verification['payload']['edition'] ?? null,
                'max_users' => $state['max_users'],
                'active_users' => $activeUsers,
                'expires_at' => $verification['payload']['expires_at'] ?? null,
            ],
        );

        return $verification['payload'] ?? [];
    }

    /**
     * Helper for official issuer / automated tests to sign a payload with an Ed25519 secret key.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function signPayload(array $payload, string $binarySecretKey): string
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = sodium_crypto_sign_detached($json, $binarySecretKey);

        return self::KEY_PREFIX
            .self::base64UrlEncode($json)
            .'.'
            .self::base64UrlEncode($signature);
    }

    /**
     * Helper for official issuer / automated tests to sign an online HTTP response body
     * with Ed25519 over `"{timestamp}.{raw_body}"` (header `X-Yankep-Signature`).
     */
    public static function signResponseBody(string $rawBody, string $timestamp, string $binarySecretKey): string
    {
        $signature = sodium_crypto_sign_detached("{$timestamp}.{$rawBody}", $binarySecretKey);

        return self::base64UrlEncode($signature);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     payload: ?array<string, mixed>,
     *     key_preview: ?string,
     *     active_users: int,
     *     max_users: ?int,
     *     remaining_seats: ?int,
     *     over_quota: bool,
     *     synced_at: string,
     *     expires_cache_at: string,
     *     sync_error: ?string
     * }
     */
    private function buildState(
        bool $valid,
        ?string $reason,
        ?array $payload,
        ?string $keyPreview,
        int $activeUsers,
        int $ttlHours,
        ?string $syncError,
        ?string $syncedAt = null,
        ?string $expiresCacheAt = null,
    ): array {
        $rawMaxUsers = $payload['max_user'] ?? $payload['max_users'] ?? null;
        $maxUsers = is_numeric($rawMaxUsers) && (int) $rawMaxUsers > 0 ? (int) $rawMaxUsers : null;
        $remainingSeats = $maxUsers !== null ? max(0, $maxUsers - $activeUsers) : null;
        $overQuota = $maxUsers !== null && $activeUsers > $maxUsers;
        $validTo = is_string($payload['valid_to'] ?? null)
            ? $payload['valid_to']
            : (is_string($payload['expires_at'] ?? null) ? $payload['expires_at'] : null);
        $expired = $this->isDateExpired($validTo);
        $daysRemaining = $expired ? 0 : $this->computeDaysRemaining($validTo);
        $expiringSoon = ! $expired
            && $daysRemaining !== null
            && $daysRemaining <= max(1, (int) config('license.warning_days', 14));

        return [
            'valid' => $expired ? false : $valid,
            'expired' => $expired,
            'days_remaining' => $daysRemaining,
            'expiring_soon' => $expiringSoon,
            'instance_id' => $this->instanceFingerprint(),
            'reason' => $expired
                ? ($reason ?? "Lisensi telah kedaluwarsa (valid to: {$validTo}). Silakan perpanjang di yankep.or.id.")
                : $reason,
            'license' => is_string($payload['license'] ?? null) ? $payload['license'] : $keyPreview,
            'tenant_code' => is_string($payload['tenant_code'] ?? null) ? $payload['tenant_code'] : TenantContext::tenant()?->code,
            'tenant_name' => is_string($payload['tenant_name'] ?? null) ? $payload['tenant_name'] : TenantContext::tenant()?->name,
            'max_user' => $maxUsers,
            'current_user' => $activeUsers,
            'valid_to' => $validTo,
            'payload' => $payload,
            'key_preview' => $keyPreview,
            'active_users' => $activeUsers,
            'max_users' => $maxUsers,
            'remaining_seats' => $remainingSeats,
            'over_quota' => $overQuota,
            'synced_at' => $syncedAt ?? now()->toIso8601String(),
            'expires_cache_at' => $expiresCacheAt ?? now()->addHours($ttlHours)->toIso8601String(),
            'sync_error' => $syncError,
        ];
    }

    /**
     * Normalize license response payload from yankep.or.id (`license`, `tenant_code`, `tenant_name`,
     * `max_user`, `current_user`, `valid_to`) while remaining compatible with legacy field names.
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizePayload(array $raw, string $rawKey, ?int $activeUsersCount): array
    {
        $license = $raw['license'] ?? $raw['lisence'] ?? $raw['license_key'] ?? $raw['license_id'] ?? $this->formatKeyPreview($rawKey);
        $tenantCode = $raw['tenant_code'] ?? $raw['tenance_code'] ?? null;
        $tenantName = $raw['tenant_name'] ?? $raw['tenance_name'] ?? $raw['hospital_name'] ?? null;
        $maxUser = $raw['max_user'] ?? $raw['max_users'] ?? null;
        $currentUser = $raw['current_user'] ?? $raw['active_users'] ?? $activeUsersCount;
        $validTo = $raw['valid_to'] ?? $raw['expires_at'] ?? null;

        return [
            ...$raw,
            'issuer' => $raw['issuer'] ?? config('license.issuer', 'https://yankep.or.id'),
            'license' => is_string($license) ? $license : null,
            'tenant_code' => is_string($tenantCode) ? $tenantCode : null,
            'tenant_name' => is_string($tenantName) ? $tenantName : null,
            'max_user' => is_numeric($maxUser) ? (int) $maxUser : null,
            'max_users' => is_numeric($maxUser) ? (int) $maxUser : null,
            'current_user' => is_numeric($currentUser) ? (int) $currentUser : null,
            'valid_to' => is_string($validTo) && trim($validTo) !== '' ? trim($validTo) : null,
            'expires_at' => is_string($validTo) && trim($validTo) !== '' ? trim($validTo) : null,
        ];
    }

    private function isDateExpired(?string $validTo): bool
    {
        $deadline = $this->parseValidToDeadline($validTo);

        return $deadline !== null && $deadline->isPast();
    }

    private function computeDaysRemaining(?string $validTo): ?int
    {
        $deadline = $this->parseValidToDeadline($validTo);
        if ($deadline === null) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInSeconds($deadline, false) / 86400));
    }

    private function parseValidToDeadline(?string $validTo): ?CarbonImmutable
    {
        if ($validTo === null || trim($validTo) === '') {
            return null;
        }

        $trimmed = trim($validTo);

        // Date-only format (e.g. "2026-12-31") remains valid until 23:59:59 of that date
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            return CarbonImmutable::parse($trimmed)->endOfDay();
        }

        return CarbonImmutable::parse($trimmed);
    }

    /**
     * Verify Ed25519 signature on `https://yankep.or.id/api/licences` HTTP response to prevent local DNS/proxy spoofing.
     */
    private function verifyOnlineResponseSignature(HttpClientResponse $response): ?string
    {
        $requireSigned = (bool) config('license.require_signed_response', false);
        $signatureHeader = $response->header('X-Yankep-Signature');
        $timestampHeader = $response->header('X-Yankep-Timestamp');

        if (! $requireSigned && $signatureHeader === '') {
            return null;
        }

        if ($signatureHeader === '' || $timestampHeader === '') {
            return 'Response server lisensi tidak memiliki tanda tangan kriptografi (X-Yankep-Signature / X-Yankep-Timestamp).';
        }

        if (! ctype_digit($timestampHeader)) {
            return 'Header X-Yankep-Timestamp pada response lisensi tidak valid.';
        }

        $maxSkew = max(30, (int) config('license.signed_response_max_skew_seconds', 300));
        if (abs(time() - (int) $timestampHeader) > $maxSkew) {
            return 'Response server lisensi telah kedaluwarsa (timestamp skew terlalu besar / potensi replay attack).';
        }

        $publicKey = base64_decode((string) config('license.public_key', ''), true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return 'Public key Ed25519 yankep.or.id belum dikonfigurasi untuk memverifikasi response online.';
        }

        $rawSignature = $this->base64UrlDecode($signatureHeader);
        if ($rawSignature === false || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return 'Format tanda tangan X-Yankep-Signature tidak valid.';
        }

        $signedMessage = "{$timestampHeader}.{$response->body()}";
        if (! sodium_crypto_sign_verify_detached($rawSignature, $signedMessage, $publicKey)) {
            return 'Tanda tangan response server lisensi tidak sah (terindikasi pemalsuan/spoofing).';
        }

        return null;
    }

    private function shouldUseOfflineVerification(string $rawKey): bool
    {
        $mode = (string) config('license.verify_mode', 'auto');
        $hasPublicKey = (string) config('license.public_key', '') !== '';

        return $mode === 'offline' || ($mode === 'auto' && str_starts_with(trim($rawKey), self::KEY_PREFIX) && $hasPublicKey);
    }

    private function isPayloadExpired(mixed $payload): bool
    {
        if (! is_array($payload)) {
            return false;
        }

        $validTo = $payload['valid_to'] ?? $payload['expires_at'] ?? null;

        return $this->isDateExpired(is_string($validTo) ? $validTo : null);
    }

    private function resolveTenantCode(?string $tenantId): ?string
    {
        if (TenantContext::tenant() !== null && ($tenantId === null || TenantContext::id() === $tenantId)) {
            return TenantContext::tenant()->code;
        }

        if ($tenantId === null) {
            return null;
        }

        return Tenant::query()->whereKey($tenantId)->value('code');
    }

    private function resolveStoredKey(?string $tenantId = null): ?string
    {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        if ($resolvedTenantId !== null) {
            $setting = TenantSetting::query()
                ->where('tenant_id', $resolvedTenantId)
                ->where('key', self::SETTING_KEY)
                ->first();
            $dbKey = data_get($setting?->value, 'license_key');
            if (is_string($dbKey) && $dbKey !== '') {
                return $dbKey;
            }
        }

        $envKey = config('license.env_key');

        return is_string($envKey) && $envKey !== '' ? $envKey : null;
    }

    private function formatKeyPreview(string $key): string
    {
        if (strlen($key) <= 22) {
            return $key;
        }

        return substr($key, 0, 16).'••••'.substr($key, -6);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string|false
    {
        $padded = str_pad(strtr($data, '-_', '+/'), strlen($data) % 4 === 0 ? strlen($data) : strlen($data) + (4 - strlen($data) % 4), '=');

        return base64_decode($padded, true);
    }
}
