<?php

declare(strict_types=1);

namespace App\Modules\IAM\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\GlobalIdentityTenant;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Services\LicenseService;
use App\Shared\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Orchestrates multi-hospital tenant switching for staff linked to a `GlobalIdentity`.
 *
 * Security invariants:
 * - Lists accessible hospitals via Zero-PII `master.global_identity_tenants` (O(1), never weakens RLS).
 * - Uses single-use, 30-second cryptographic handoff tokens in Cache/Redis (`Cache::pull` anti-replay).
 * - Always verifies target tenant is active, membership is active, global identity is active,
 *   and target tenant license is not expired.
 */
final class TenantSwitcherService
{
    public const HANDOFF_TTL_SECONDS = 30;

    private const CACHE_PREFIX = 'his:tenant_handoff:';

    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
        private readonly LicenseService $licenseService,
    ) {}

    /**
     * List all active hospital tenants the given user can switch to via their GlobalIdentity.
     *
     * @return Collection<int, array{id: string, code: string, name: string, subdomain: string, current: bool}>
     */
    public function accessibleTenantsFor(?User $user): Collection
    {
        if ($user === null || $user->global_identity_id === null) {
            return collect();
        }

        $currentTenantId = TenantContext::id();

        return GlobalIdentityTenant::query()
            ->with('tenant')
            ->where('global_identity_id', $user->global_identity_id)
            ->where('is_active', true)
            ->get()
            ->filter(static fn (GlobalIdentityTenant $m): bool => $m->tenant !== null && $m->tenant->is_active)
            ->sortBy(static fn (GlobalIdentityTenant $m): string => (string) $m->tenant?->name)
            ->values()
            ->map(static function (GlobalIdentityTenant $membership) use ($currentTenantId): array {
                /** @var Tenant $tenant */
                $tenant = $membership->tenant;

                return [
                    'id' => $tenant->id,
                    'code' => $tenant->code,
                    'name' => $tenant->name,
                    'subdomain' => $tenant->subdomain,
                    'current' => $tenant->id === $currentTenantId,
                ];
            });
    }

    /**
     * Initiate a secure one-time handoff from the current hospital tenant to a target hospital tenant.
     *
     * @return array{target_tenant: Tenant, token: string, redirect_url: string}
     */
    public function initiateSwitch(User $user, string $targetTenantId, Request $request): array
    {
        if ($user->global_identity_id === null) {
            abort(403, 'Akun Anda belum terhubung ke identitas lintas rumah sakit.');
        }

        $user->loadMissing('globalIdentity');
        if ($user->globalIdentity === null || ! $user->globalIdentity->is_active) {
            abort(403, 'Identitas global akun Anda sedang tidak aktif.');
        }

        /** @var GlobalIdentityTenant|null $membership */
        $membership = GlobalIdentityTenant::query()
            ->with('tenant')
            ->where('global_identity_id', $user->global_identity_id)
            ->where('tenant_id', $targetTenantId)
            ->where('is_active', true)
            ->first();

        if ($membership === null || $membership->tenant === null || ! $membership->tenant->is_active) {
            abort(403, 'Anda tidak memiliki keanggotaan aktif pada rumah sakit tujuan.');
        }

        $targetTenant = $membership->tenant;
        $token = Str::random(64);
        $cacheKey = self::CACHE_PREFIX.hash('sha256', $token);

        Cache::put($cacheKey, [
            'global_identity_id' => $user->global_identity_id,
            'source_tenant_id' => $user->tenant_id,
            'target_tenant_id' => $targetTenant->id,
            'target_user_id' => $membership->user_id,
        ], now()->addSeconds(self::HANDOFF_TTL_SECONDS));

        $this->auditLogger->log(
            AuthEventType::TENANT_SWITCHED->value,
            actorUserId: $user->id,
            metadata: [
                'direction' => 'outbound',
                'source_tenant_id' => $user->tenant_id,
                'target_tenant_id' => $targetTenant->id,
                'target_tenant_code' => $targetTenant->code,
            ],
            ipAddress: $request->ip(),
        );

        return [
            'target_tenant' => $targetTenant,
            'token' => $token,
            'redirect_url' => $this->buildHandoffUrl($request, $targetTenant, $token),
        ];
    }

    /**
     * Atomically consume a one-time handoff token inside the target tenant's RLS context.
     */
    public function consumeHandoff(string $token, Request $request): User
    {
        $cacheKey = self::CACHE_PREFIX.hash('sha256', $token);

        /** @var array{global_identity_id: string, source_tenant_id: string, target_tenant_id: string, target_user_id: string}|null $payload */
        $payload = Cache::pull($cacheKey);

        if (! is_array($payload) || ($payload['target_tenant_id'] ?? null) !== TenantContext::id()) {
            abort(403, 'Token perpindahan rumah sakit tidak valid atau sudah kedaluwarsa.');
        }

        if ($this->licenseService->isExpired()) {
            $this->licenseService->assertLicenseNotExpiredForLogin();
        }

        /** @var User|null $targetUser */
        $targetUser = User::query()
            ->with(['roles', 'globalIdentity'])
            ->whereKey($payload['target_user_id'])
            ->first();

        if (
            $targetUser === null
            || ! $targetUser->is_active
            || $targetUser->global_identity_id !== $payload['global_identity_id']
            || $targetUser->globalIdentity === null
            || ! $targetUser->globalIdentity->is_active
            || $targetUser->isEffectivelyLocked()
        ) {
            abort(403, 'Akun Anda pada rumah sakit tujuan tidak aktif atau terkunci.');
        }

        $this->auditLogger->log(
            AuthEventType::TENANT_SWITCHED->value,
            actorUserId: $targetUser->id,
            metadata: [
                'direction' => 'inbound',
                'source_tenant_id' => $payload['source_tenant_id'],
                'target_tenant_id' => $targetUser->tenant_id,
            ],
            ipAddress: $request->ip(),
        );

        return $targetUser;
    }

    private function buildHandoffUrl(Request $request, Tenant $targetTenant, string $token): string
    {
        $host = $request->getHost();
        $baseDomain = (string) config('his.base_domain', 'localhost');
        $suffix = '.'.$baseDomain;

        if ($baseDomain !== '' && str_ends_with($host, $suffix)) {
            $scheme = $request->getScheme();
            $port = $request->getPort();
            $portPart = ($port !== null && ! in_array($port, [80, 443], true)) ? ':'.$port : '';
            $path = route('auth.tenant.handoff', ['token' => $token], false);

            return "{$scheme}://{$targetTenant->subdomain}{$suffix}{$portPart}{$path}";
        }

        return route('auth.tenant.handoff', [
            'token' => $token,
            'tenant_code' => $targetTenant->code,
        ]);
    }
}
