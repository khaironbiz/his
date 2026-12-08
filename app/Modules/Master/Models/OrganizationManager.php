<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\OrganizationManagerRole;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Structural manager / PIC assignment for a hospital organization unit (`master.organization_managers`).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $organization_id
 * @property string $user_id
 * @property OrganizationManagerRole $role_title
 * @property string|null $custom_title
 * @property bool $is_primary
 * @property bool $can_manage_sub_orgs
 * @property bool $can_manage_locations
 * @property bool $can_manage_schedules
 * @property bool $can_manage_staff
 * @property bool $can_approve_pr
 * @property Carbon|null $effective_from
 * @property Carbon|null $effective_to
 * @property bool $is_active
 * @property string|null $notes
 * @property string|null $assigned_by
 */
class OrganizationManager extends BaseTenantModel
{
    protected $table = 'master.organization_managers';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'user_id',
        'role_title',
        'custom_title',
        'is_primary',
        'can_manage_sub_orgs',
        'can_manage_locations',
        'can_manage_schedules',
        'can_manage_staff',
        'can_approve_pr',
        'effective_from',
        'effective_to',
        'is_active',
        'notes',
        'assigned_by',
    ];

    protected function casts(): array
    {
        return [
            'role_title' => OrganizationManagerRole::class,
            'is_primary' => 'boolean',
            'can_manage_sub_orgs' => 'boolean',
            'can_manage_locations' => 'boolean',
            'can_manage_schedules' => 'boolean',
            'can_manage_staff' => 'boolean',
            'can_approve_pr' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to assignments that are active and within their effective date window.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrentlyEffective(Builder $query, ?Carbon $asOf = null): Builder
    {
        $date = ($asOf ?? now())->toDateString();

        return $query
            ->where('is_active', true)
            ->where(static function (Builder $q) use ($date): void {
                $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(static function (Builder $q) use ($date): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            });
    }

    public function isCurrentlyEffective(?Carbon $asOf = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today = ($asOf ?? now())->startOfDay();

        if ($this->effective_from !== null && $this->effective_from->startOfDay()->gt($today)) {
            return false;
        }

        if ($this->effective_to !== null && $this->effective_to->startOfDay()->lt($today)) {
            return false;
        }

        return true;
    }

    public function displayTitle(): string
    {
        return $this->custom_title !== null && trim($this->custom_title) !== ''
            ? trim($this->custom_title)
            : $this->role_title->label();
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
