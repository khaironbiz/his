<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\GenerateSlotsDto;
use Illuminate\Foundation\Http\FormRequest;

final class GenerateSlotsRequest extends FormRequest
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
            'schedule_id' => ['nullable', 'uuid'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ];
    }

    public function toDto(): GenerateSlotsDto
    {
        $v = $this->validated();

        return new GenerateSlotsDto(
            startDate: (string) $v['start_date'],
            endDate: (string) $v['end_date'],
            scheduleId: $v['schedule_id'] ?? null,
        );
    }
}
