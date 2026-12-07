<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveKfaSubstanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $kfaSystemId = app(KfaSubstanceService::class)->ensureKfaCodeSystem()->id;
        /** @var TerminologyConcept|null $concept */
        $concept = $this->route('concept');

        $uniqueCode = Rule::unique(TerminologyConcept::class, 'code')
            ->where('code_system_id', $kfaSystemId);

        if ($concept !== null) {
            $uniqueCode->ignore($concept->id);
        }

        return [
            'code' => ['required', 'string', 'max:64', $uniqueCode],
            'display' => ['required', 'string', 'max:255'],
            'definition' => ['nullable', 'string', 'max:1000'],
            'substance_code' => ['nullable', 'string', 'max:64'],
            'atc_code' => ['nullable', 'string', 'max:32'],
            'default_uom' => ['nullable', 'string', 'max:32'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
