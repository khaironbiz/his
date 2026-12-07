<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profession extends BaseTenantModel
{
    protected $table = 'master.professions';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'is_clinical',
        'is_active',
        'fhir_code',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_clinical' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Practitioner, $this>
     */
    public function practitioners(): HasMany
    {
        return $this->hasMany(Practitioner::class, 'profession_id');
    }

    /**
     * @param  Builder<Profession>  $query
     * @return Builder<Profession>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<Profession>  $query
     * @return Builder<Profession>
     */
    public function scopeClinical(Builder $query): Builder
    {
        return $query->where('is_clinical', true);
    }
}
