<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Illuminate\Support\Facades\DB;

/**
 * Centralized manager for the active multi-tenant context.
 *
 * Coordinates both the Laravel service container (`current_tenant_id`)
 * and the PostgreSQL session variable (`app.current_tenant_id`) used by
 * Row-Level Security (RLS) policies.
 *
 * Designed to be FrankenPHP / Octane worker-safe: callers MUST invoke
 * `TenantContext::clear()` inside a `finally` block.
 */
final class TenantContext
{
    public const CONTAINER_KEY = 'current_tenant_id';

    public const TENANT_MODEL_KEY = 'current_tenant';

    public const PG_SETTING = 'app.current_tenant_id';

    /**
     * Activate tenant context in both Laravel container and PostgreSQL RLS session.
     */
    public static function set(string $tenantId, ?object $tenant = null): void
    {
        if (SchemaTable::isPostgres()) {
            DB::statement("SELECT set_config('".self::PG_SETTING."', ?, false)", [$tenantId]);
        }

        app()->instance(self::CONTAINER_KEY, $tenantId);

        if ($tenant !== null) {
            app()->instance(self::TENANT_MODEL_KEY, $tenant);
        }
    }

    /**
     * Retrieve the active tenant UUID, or null if not set.
     */
    public static function id(): ?string
    {
        if (! app()->bound(self::CONTAINER_KEY)) {
            return null;
        }

        $tenantId = app()->make(self::CONTAINER_KEY);

        return is_string($tenantId) && $tenantId !== '' ? $tenantId : null;
    }

    /**
     * Retrieve the active Tenant model instance if bound.
     */
    public static function tenant(): ?object
    {
        return app()->bound(self::TENANT_MODEL_KEY)
            ? app()->make(self::TENANT_MODEL_KEY)
            : null;
    }

    /**
     * Reset tenant context in PostgreSQL session and Laravel container.
     * MUST be called inside `finally` blocks to prevent cross-tenant leakage.
     */
    public static function clear(): void
    {
        if (SchemaTable::isPostgres()) {
            DB::statement("SELECT set_config('".self::PG_SETTING."', '', false)");
        }

        app()->forgetInstance(self::CONTAINER_KEY);
        app()->forgetInstance(self::TENANT_MODEL_KEY);
    }

    /**
     * Execute a callback within an isolated tenant context, guaranteeing cleanup.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    public static function run(string $tenantId, callable $callback, ?object $tenant = null): mixed
    {
        $previousId = self::id();
        $previousTenant = self::tenant();

        self::set($tenantId, $tenant);

        try {
            return $callback();
        } finally {
            if ($previousId !== null) {
                self::set($previousId, $previousTenant);
            } else {
                self::clear();
            }
        }
    }
}
