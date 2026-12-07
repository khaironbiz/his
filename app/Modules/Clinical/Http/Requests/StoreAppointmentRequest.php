<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\BookAppointmentDto;
use Illuminate\Foundation\Http\FormRequest;

final class StoreAppointmentRequest extends FormRequest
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
            'patient_id' => ['required', 'uuid'],
            'schedule_slot_id' => ['required', 'uuid'],
            'payer_id' => ['nullable', 'uuid'],
            'reason_text' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function toDto(): BookAppointmentDto
    {
        $validated = $this->validated();

        return new BookAppointmentDto(
            patientId: (string) $validated['patient_id'],
            scheduleSlotId: (string) $validated['schedule_slot_id'],
            bookedByUserId: (string) $this->user()->id,
            payerId: $validated['payer_id'] ?? null,
            reasonText: isset($validated['reason_text']) && trim((string) $validated['reason_text']) !== '' ? trim((string) $validated['reason_text']) : null,
        );
    }
}
