<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Shared\Models\BaseTenantModel;
use App\Shared\Traits\RecordProvenance;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicationDispense extends BaseTenantModel
{
    use RecordProvenance;

    protected $table = 'pharmacy.medication_dispenses';

    protected $fillable = [
        'tenant_id', 'medication_request_id', 'warehouse_id',
        'dispensed_by', 'double_check_by', 'double_check_at', 'dispensed_at',
    ];

    protected function casts(): array
    {
        return [
            'double_check_at' => 'datetime',
            'dispensed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<MedicationDispenseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MedicationDispenseItem::class, 'medication_dispense_id');
    }
}
