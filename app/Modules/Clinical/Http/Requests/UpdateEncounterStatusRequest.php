<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\TransitionEncounterStatusDto;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateEncounterStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in(array_map(static fn (FhirEncounterStatus $s): string => $s->value, FhirEncounterStatus::cases()))],
            'discharge_disposition' => ['nullable', Rule::in(['home', 'referred', 'aps', 'deceased', 'other'])],
            'cancel_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toDto(): TransitionEncounterStatusDto
    {
        $validated = $this->validated();

        return new TransitionEncounterStatusDto(
            targetStatus: FhirEncounterStatus::from((string) $validated['status']),
            actorUserId: (string) $this->user()->id,
            dischargeDisposition: $validated['discharge_disposition'] ?? null,
            cancelReason: $validated['cancel_reason'] ?? null,
        );
    }
}
