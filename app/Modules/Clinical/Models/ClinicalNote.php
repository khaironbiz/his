<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Models;

use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Profession;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalNote extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'clinical.clinical_notes';

    protected $fillable = [
        'tenant_id',
        'encounter_id',
        'author_id',
        'profession_id',
        'subjective',
        'objective',
        'assessment',
        'plan',
        'signed_at',
        'verified_by_dpjp_id',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Encounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * @return BelongsTo<Profession, $this>
     */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(Profession::class, 'profession_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedByDpjp(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_dpjp_id');
    }

    public function resolvedProfessionName(): string
    {
        if ($this->profession !== null && $this->profession->name !== '') {
            return $this->profession->name;
        }

        $roleNames = $this->author?->roles->pluck('name')->filter()->implode(', ');

        return is_string($roleNames) && $roleNames !== '' ? $roleNames : 'Tenaga Medis';
    }
}
