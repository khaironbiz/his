<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Master\Models\PayerPlan;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tariff extends BaseTenantModel
{
    protected $table = 'billing.tariffs';

    protected $fillable = [
        'tenant_id',
        'tariff_category_id',
        'payer_plan_id',
        'code',
        'care_class',
        'name',
        'amount',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<TariffCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(TariffCategory::class, 'tariff_category_id');
    }

    /**
     * @return BelongsTo<PayerPlan, $this>
     */
    public function payerPlan(): BelongsTo
    {
        return $this->belongsTo(PayerPlan::class, 'payer_plan_id');
    }

    public function careClassEnum(): ?InpatientCareClass
    {
        return InpatientCareClass::tryFrom((string) $this->care_class);
    }
}
