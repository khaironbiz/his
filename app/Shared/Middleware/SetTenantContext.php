<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active hospital tenant and binds PostgreSQL RLS session context.
 *
 * FrankenPHP / Octane safe: ALWAYS resets `app.current_tenant_id` and container
 * bindings inside a `finally` block so long-lived workers never leak tenant
 * context across requests.
 */
final class SetTenantContext
{
    public const LOCAL_TENANT_COOKIE = 'his_tenant_code';

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->resolveTenant($request);

        if ($tenant === null || ! $tenant->is_active) {
            abort(404, 'Hospital tenant not found or inactive.');
        }

        TenantContext::set((string) $tenant->getKey(), $tenant);

        try {
            return $next($request);
        } finally {
            TenantContext::clear();
        }
    }

    private function resolveTenant(Request $request): ?Tenant
    {
        // 1. Subdomain resolution (e.g. rs-harapan.his.rs-anda.id)
        $subdomain = $this->extractSubdomain($request->getHost());
        if ($subdomain !== null) {
            $tenant = Tenant::query()->where('subdomain', $subdomain)->first();
            if ($tenant !== null) {
                return $tenant;
            }
        }

        // 2. Explicit header (useful for API bridging / automated tests)
        $headerCode = $request->header('X-Tenant-Code');
        if (is_string($headerCode) && $headerCode !== '') {
            $tenant = Tenant::query()->where('code', $headerCode)->first();
            if ($tenant !== null) {
                return $tenant;
            }
        }

        // 3. Local / testing handoff query, cookie, or default configured tenant code
        if (app()->environment(['local', 'testing'])) {
            $queryCode = $request->query('tenant_code');
            if (is_string($queryCode) && $queryCode !== '' && str_starts_with($request->path(), 'auth/tenant-handoff/')) {
                $tenant = Tenant::query()->where('code', $queryCode)->first();
                if ($tenant !== null) {
                    return $tenant;
                }
            }

            $cookieCode = $request->cookie(self::LOCAL_TENANT_COOKIE);
            if (is_string($cookieCode) && $cookieCode !== '') {
                $tenant = Tenant::query()->where('code', $cookieCode)->first();
                if ($tenant !== null) {
                    return $tenant;
                }
            }

            $defaultCode = (string) config('his.default_tenant_code');

            if ($defaultCode !== '') {
                return Tenant::query()->where('code', $defaultCode)->first();
            }
        }

        return null;
    }

    private function extractSubdomain(string $host): ?string
    {
        $baseDomain = (string) config('his.base_domain', 'localhost');
        $suffix = '.'.$baseDomain;

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        return $subdomain !== '' && ! str_contains($subdomain, '.') ? $subdomain : null;
    }
}
