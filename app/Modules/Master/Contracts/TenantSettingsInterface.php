<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

/**
 * Cross-module read contract for tenant-scoped hospital configuration (`master.tenant_settings`).
 *
 * Modules outside `Master` MUST read tenant settings through this contract rather than
 * querying `TenantSetting` Eloquent models directly.
 */
interface TenantSettingsInterface
{
    public function get(string $key, mixed $default = null, ?string $tenantId = null): mixed;

    public function getString(string $key, string $default = '', ?string $tenantId = null): string;

    public function getInt(string $key, int $default = 0, ?string $tenantId = null): int;

    public function getFloat(string $key, float $default = 0.0, ?string $tenantId = null): float;

    public function getBool(string $key, bool $default = false, ?string $tenantId = null): bool;

    /**
     * @return array<string, mixed>
     */
    public function getGroup(string $group, ?string $tenantId = null): array;

    public function invalidateCache(?string $tenantId = null): void;
}
