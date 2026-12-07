<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayerPlan extends BaseTenantModel
{
    protected $table = 'master.payer_plans';

    protected $fillable = [
        'tenant_id',
        'payer_id',
        'class_name',
        'coverage_rules',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'coverage_rules' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class, 'payer_id');
    }
}
