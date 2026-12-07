<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\BlockDoctorLeaveDto;
use Illuminate\Foundation\Http\FormRequest;

final class BlockDoctorLeaveRequest extends FormRequest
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
            'schedule_id' => ['nullable', 'uuid'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function toDto(): BlockDoctorLeaveDto
    {
        $v = $this->validated();

        return new BlockDoctorLeaveDto(
            practitionerId: (string) $v['practitioner_id'],
            startDate: (string) $v['start_date'],
            endDate: (string) $v['end_date'],
            reason: trim((string) $v['reason']),
            scheduleId: $v['schedule_id'] ?? null,
        );
    }
}
