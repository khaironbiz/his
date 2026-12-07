<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\Enums\EncounterCareStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateEncounterCareStageRequest extends FormRequest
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
            'care_stage' => ['required', Rule::in(array_map(static fn (EncounterCareStage $s): string => $s->value, EncounterCareStage::cases()))],
            'discharge_disposition' => ['nullable', Rule::in(['home', 'referred', 'aps', 'deceased', 'other'])],
        ];
    }
}
