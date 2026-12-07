<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateEncounterDpjpRequest extends FormRequest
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
            'dpjp_practitioner_id' => ['required', 'uuid'],
        ];
    }
}
