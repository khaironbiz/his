<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models;

use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tenant-scoped user role (`master.roles`).
 */
class Role extends BaseTenantModel
{
    protected $table = 'master.roles';

    protected $fillable = ['tenant_id', 'code', 'name', 'description', 'is_system'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            SchemaTable::name('master.role_permissions'),
            'role_id',
            'permission_id',
        )->withTimestamps();
    }
}
