<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\PayerType;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payer extends BaseTenantModel
{
    protected $table = 'master.payers';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => PayerType::class,
            'is_active' => 'boolean',
        ];
    }

    public function plans(): HasMany
    {
        return $this->hasMany(PayerPlan::class, 'payer_id')->orderBy('class_name');
    }
}
