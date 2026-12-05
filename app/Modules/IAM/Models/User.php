<?php

declare(strict_types=1);

namespace App\Modules\IAM\Models;

use App\Shared\Support\SchemaTable;
use App\Shared\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Tenant-scoped hospital staff account (`master.users`).
 *
 * Authentication uses `username` + hashed `PIN` (`pin_hash`) + Google Authenticator TOTP.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string $username
 * @property string $pin_hash
 * @property string|null $totp_secret_encrypted
 * @property Carbon|null $totp_confirmed_at
 * @property string|null $recovery_codes_encrypted
 * @property int $failed_login_attempts
 * @property Carbon|null $locked_until
 * @property Carbon|null $last_login_at
 * @property bool $is_active
 */
class User extends Authenticatable
{
    use BelongsToTenant;
    use HasUuids;
    use Notifiable;

    protected $table = 'master.users';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'username',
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
        'remember_token',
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

    public function getTable(): string
    {
        return SchemaTable::name(parent::getTable(), $this->getConnectionName());
    }

    public function getAuthPasswordName(): string
    {
        return 'pin_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->pin_hash;
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            SchemaTable::name('master.user_roles'),
            'user_id',
            'role_id',
        )->withTimestamps();
    }

    /**
     * @param  string|array<int, string>  $roleCodes
     */
    public function hasRole(string|array $roleCodes): bool
    {
        $codes = is_array($roleCodes) ? $roleCodes : [$roleCodes];

        return $this->roles->contains(
            static fn (Role $role): bool => in_array($role->code, $codes, true)
        );
    }

    public function hasPermission(string $permissionName): bool
    {
        $this->loadMissing('roles.permissions');

        foreach ($this->roles as $role) {
            if ($role->permissions->contains('name', $permissionName)) {
                return true;
            }
        }

        return false;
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
