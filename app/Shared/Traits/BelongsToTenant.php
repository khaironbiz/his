<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Application-layer Multi-Tenant defense-in-depth trait.
 *
 * Complements PostgreSQL Row-Level Security (RLS) by:
 * 1. Applying a fail-closed Global Scope filtering by `tenant_id`.
 * 2. Automatically populating `tenant_id` on model creation.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', static function (Builder $builder): void {
            $tenantId = TenantContext::id();

            if ($tenantId === null) {
                // Fail-closed: never return cross-tenant records when context is missing.
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->qualifyColumn('tenant_id'), $tenantId);
        });

        static::creating(static function (Model $model): void {
            if (! empty($model->getAttribute('tenant_id'))) {
                return;
            }

            $tenantId = TenantContext::id();

            if ($tenantId === null) {
                throw new RuntimeException(
                    sprintf('Cannot create tenant-scoped model [%s] without an active tenant context.', $model::class)
                );
            }

            $model->setAttribute('tenant_id', $tenantId);
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
