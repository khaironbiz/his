<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\IAM\Models\User;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Practitioner extends BaseTenantModel
{
    protected $table = 'master.practitioners';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'profession_id',
        'full_name',
        'str_number',
        'sip_number',
        'ihs_practitioner_id',
        'specialty',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Profession, $this>
     */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(Profession::class, 'profession_id');
    }

    /**
     * @return HasMany<PractitionerRole, $this>
     */
    public function practitionerRoles(): HasMany
    {
        return $this->hasMany(PractitionerRole::class, 'practitioner_id');
    }
}
