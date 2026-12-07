<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveScheduleDto;
use Illuminate\Foundation\Http\FormRequest;

final class SaveScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'practitioner_id' => ['required', 'uuid'],
            'location_id' => ['required', 'uuid'],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'quota' => ['required', 'integer', 'min:1', 'max:200'],
            'slot_duration_minutes' => ['required', 'integer', 'min:5', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'comment' => ['nullable', 'string', 'max:255'],
            'fhir_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function toDto(): SaveScheduleDto
    {
        $v = $this->validated();

        return new SaveScheduleDto(
            practitionerId: (string) $v['practitioner_id'],
            locationId: (string) $v['location_id'],
            dayOfWeek: (int) $v['day_of_week'],
            startTime: (string) $v['start_time'],
            endTime: (string) $v['end_time'],
            quota: (int) $v['quota'],
            slotDurationMinutes: (int) $v['slot_duration_minutes'],
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
            comment: isset($v['comment']) && trim((string) $v['comment']) !== '' ? trim((string) $v['comment']) : null,
            fhirId: isset($v['fhir_id']) && trim((string) $v['fhir_id']) !== '' ? trim((string) $v['fhir_id']) : null,
        );
    }
}
