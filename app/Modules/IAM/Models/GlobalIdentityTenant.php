<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models;

use App\Modules\Master\Models\Tenant;
use App\Shared\Models\BaseGlobalModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zero-PII global membership index (`master.global_identity_tenants`, non-RLS).
 *
 * Maps a `GlobalIdentity` to its active `Tenant` and tenant-scoped `User` UUIDs
 * so the Tenant Switcher can list accessible hospitals in O(1) without bypassing RLS
 * on `master.users`.
 *
 * @property string $id
 * @property string $global_identity_id
 * @property string $tenant_id
 * @property string $user_id
 * @property bool $is_active
 */
class GlobalIdentityTenant extends BaseGlobalModel
{
    protected $table = 'master.global_identity_tenants';

    protected $fillable = [
        'global_identity_id',
        'tenant_id',
        'user_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<GlobalIdentity, $this>
     */
    public function globalIdentity(): BelongsTo
    {
        return $this->belongsTo(GlobalIdentity::class, 'global_identity_id');
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
