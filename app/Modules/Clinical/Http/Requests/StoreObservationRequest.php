<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\RecordObservationDto;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Services\ObservationService;
use Illuminate\Foundation\Http\FormRequest;

final class StoreObservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['perawat', 'dokter', 'admin']) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'loinc_code' => ['required', 'string', 'max:32'],
            'display_name' => ['nullable', 'string', 'max:120'],
            'value_numeric' => ['nullable', 'numeric'],
            'value_string' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function toDto(Encounter $encounter): RecordObservationDto
    {
        $loinc = (string) $this->validated('loinc_code');
        $defaults = ObservationService::standardVitals()[$loinc] ?? ['display' => $loinc, 'unit' => null];

        return new RecordObservationDto(
            encounterId: $encounter->id,
            patientId: $encounter->patient_id,
            loincCode: $loinc,
            displayName: (string) ($this->validated('display_name') ?: $defaults['display']),
            valueNumeric: $this->validated('value_numeric') !== null ? (float) $this->validated('value_numeric') : null,
            valueString: $this->validated('value_string'),
            unit: $this->validated('unit') ?: $defaults['unit'],
            recordedBy: (string) $this->user()->id,
        );
    }
}
