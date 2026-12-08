<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\IAM\Models\User;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-scoped Hospital Configuration (`master.tenant_settings`).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $key
 * @property string $group
 * @property array<string, mixed>|null $value
 * @property bool $is_encrypted
 * @property string|null $updated_by
 */
class TenantSetting extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'master.tenant_settings';

    protected $fillable = [
        'tenant_id',
        'key',
        'group',
        'value',
        'is_encrypted',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'array',
            'is_encrypted' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
