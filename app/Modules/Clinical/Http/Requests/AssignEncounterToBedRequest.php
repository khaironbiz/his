<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\AssignEncounterToBedDto;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Models\Practitioner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignEncounterToBedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasRole('admission');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'encounter_id' => ['required', 'uuid', Rule::exists(Encounter::class, 'id')],
            'dpjp_practitioner_id' => ['nullable', 'uuid', Rule::exists(Practitioner::class, 'id')],
            'sep_number' => ['nullable', 'string', 'max:48'],
            'reason' => ['nullable', 'string', 'max:500'],
            'ward_id' => ['nullable', 'uuid'],
        ];
    }

    public function toDto(string $bedLocationId): AssignEncounterToBedDto
    {
        return new AssignEncounterToBedDto(
            encounterId: (string) $this->validated('encounter_id'),
            bedLocationId: $bedLocationId,
            actorUserId: (string) $this->user()->id,
            dpjpPractitionerId: $this->filled('dpjp_practitioner_id') ? (string) $this->validated('dpjp_practitioner_id') : null,
            sepNumber: $this->filled('sep_number') ? trim((string) $this->validated('sep_number')) : null,
            reason: $this->filled('reason') ? trim((string) $this->validated('reason')) : null,
        );
    }
}
