<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\TransferEncounterLocationDto;
use Illuminate\Foundation\Http\FormRequest;

final class TransferEncounterLocationRequest extends FormRequest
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
            'location_id' => ['required', 'uuid'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toDto(): TransferEncounterLocationDto
    {
        $validated = $this->validated();

        return new TransferEncounterLocationDto(
            newLocationId: (string) $validated['location_id'],
            actorUserId: (string) $this->user()->id,
            reason: $validated['reason'] ?? null,
        );
    }
}
