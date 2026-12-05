<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationRequestIngredient extends BaseTenantModel
{
    protected $table = 'pharmacy.medication_request_ingredients';

    protected $fillable = ['tenant_id', 'medication_request_item_id', 'medication_id', 'qty', 'uom'];

    /**
     * @return BelongsTo<Medication, $this>
     */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'medication_id');
    }
}
