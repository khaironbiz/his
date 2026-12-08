<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TariffCategory extends BaseTenantModel
{
    public const CODE_ACCOMMODATION = 'ACCOMMODATION';

    protected $table = 'billing.tariff_categories';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
    ];

    /**
     * @return HasMany<Tariff, $this>
     */
    public function tariffs(): HasMany
    {
        return $this->hasMany(Tariff::class, 'tariff_category_id');
    }
}
