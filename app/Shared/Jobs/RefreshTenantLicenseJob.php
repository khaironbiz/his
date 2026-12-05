<?php

declare(strict_types=1);

namespace App\Shared\Jobs;

use App\Shared\Services\LicenseService;

/**
 * Background job that refreshes a tenant's license status and active user count
 * in Redis (24-hour TTL, re-synced every hour and after user mutations).
 */
final class RefreshTenantLicenseJob extends TenantAwareJob
{
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        string $tenantId,
        public readonly bool $forceOnline = true,
    ) {
        parent::__construct($tenantId);
    }

    protected function handleForTenant(): void
    {
        app(LicenseService::class)->refreshTenantLicense(
            tenantId: $this->tenantId,
            forceOnline: $this->forceOnline,
        );
    }
}
