<?php

declare(strict_types=1);

namespace App\Shared\Jobs;

use App\Shared\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Base class for all multi-tenant queued jobs (SATUSEHAT, BPJS, heavy exports).
 *
 * Guarantees that PostgreSQL RLS (`app.current_tenant_id`) is initialized before
 * job execution and cleared in a `finally` block afterward.
 */
abstract class TenantAwareJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $tenantId,
    ) {}

    final public function handle(): void
    {
        TenantContext::set($this->tenantId);

        try {
            $this->handleForTenant();
        } finally {
            TenantContext::clear();
        }
    }

    /**
     * Implement tenant-scoped job logic here.
     */
    abstract protected function handleForTenant(): void;
}
