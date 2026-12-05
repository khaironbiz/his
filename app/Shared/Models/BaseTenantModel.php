<?php

declare(strict_types=1);

namespace App\Shared\Models;

use App\Shared\Traits\BelongsToTenant;

/**
 * Base Eloquent model for all 99 tenant-scoped business tables.
 *
 * Automatically enforces:
 * - UUID primary keys (via BaseGlobalModel)
 * - Explicit PostgreSQL schema table resolution
 * - Application-layer tenant isolation & auto-fill `tenant_id` (via BelongsToTenant)
 */
abstract class BaseTenantModel extends BaseGlobalModel
{
    use BelongsToTenant;
}
