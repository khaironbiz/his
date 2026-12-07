<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Modules\Master\Models\TerminologyConcept;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicationIngredient extends BaseTenantModel
{
    protected $table = 'pharmacy.medication_ingredients';

    protected $fillable = [
        'tenant_id',
        'medication_id',
        'bza_concept_id',
        'kfa_substance_code',
        'substance_code',
        'substance_name',
        'is_active',
        'strength_numerator_value',
        'strength_numerator_uom',
        'strength_denominator_value',
        'strength_denominator_uom',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'strength_numerator_value' => 'decimal:4',
            'strength_denominator_value' => 'decimal:4',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Medication, $this> */
    public function medication(): BelongsTo
    {
        return $this->belongsTo(Medication::class, 'medication_id');
    }

    /** @return BelongsTo<TerminologyConcept, $this> */
    public function bzaConcept(): BelongsTo
    {
        return $this->belongsTo(TerminologyConcept::class, 'bza_concept_id');
    }

    /**
     * Format kekuatan kandungan secara ringkas (mis. "500 mg / TAB" atau "120 mg / 5 mL").
     */
    public function formattedStrength(): ?string
    {
        if ($this->strength_numerator_value === null) {
            return null;
        }

        $num = rtrim(rtrim((string) $this->strength_numerator_value, '0'), '.');
        $numPart = trim($num.' '.($this->strength_numerator_uom ?? ''));

        if ($this->strength_denominator_uom === null || $this->strength_denominator_uom === '') {
            return $numPart;
        }

        $denVal = (float) ($this->strength_denominator_value ?? 1);
        $denStr = $denVal === 1.0
            ? $this->strength_denominator_uom
            : rtrim(rtrim((string) $this->strength_denominator_value, '0'), '.').' '.$this->strength_denominator_uom;

        return "{$numPart} / {$denStr}";
    }
}
