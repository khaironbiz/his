<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models;

use App\Shared\Models\BaseGlobalModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Global staff login identity (`master.global_identities`, non-RLS).
 *
 * Allows a single doctor/staff member to share one PIN + Google Authenticator TOTP
 * across multiple hospital tenants while each hospital retains its own isolated
 * `master.users`, `master.user_roles`, and `master.practitioners` records under RLS.
 *
 * @property string $id
 * @property string $email
 * @property string $full_name
 * @property string|null $ihs_practitioner_id
 * @property string $pin_hash
 * @property string|null $totp_secret_encrypted
 * @property Carbon|null $totp_confirmed_at
 * @property string|null $recovery_codes_encrypted
 * @property int $failed_login_attempts
 * @property Carbon|null $locked_until
 * @property Carbon|null $last_login_at
 * @property bool $is_active
 */
class GlobalIdentity extends BaseGlobalModel
{
    protected $table = 'master.global_identities';

    protected $fillable = [
        'email',
        'full_name',
        'ihs_practitioner_id',
        'pin_hash',
        'totp_secret_encrypted',
        'totp_confirmed_at',
        'recovery_codes_encrypted',
        'failed_login_attempts',
        'locked_until',
        'last_login_at',
        'is_active',
    ];

    protected $hidden = [
        'pin_hash',
        'totp_secret_encrypted',
        'recovery_codes_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'totp_confirmed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'failed_login_attempts' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<GlobalIdentityTenant, $this>
     */
    public function tenantMemberships(): HasMany
    {
        return $this->hasMany(GlobalIdentityTenant::class, 'global_identity_id');
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function hasConfirmedTotp(): bool
    {
        return $this->totp_secret_encrypted !== null && $this->totp_confirmed_at !== null;
    }
}
