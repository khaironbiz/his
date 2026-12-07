<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveTerminologyConceptDto;
use App\Modules\Master\Models\CodeSystem;
use App\Modules\Master\Models\TerminologyConcept;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreTerminologyConceptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge([
                'code' => trim($this->input('code')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var TerminologyConcept|null $current */
        $current = $this->route('concept');
        $codeSystemId = (string) ($this->input('code_system_id') ?? $current?->code_system_id ?? '');

        return [
            'code_system_id' => ['required', 'uuid', Rule::exists(CodeSystem::class, 'id')],
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique(TerminologyConcept::class, 'code')
                    ->where('code_system_id', $codeSystemId)
                    ->ignore($current?->id),
            ],
            'display' => ['required', 'string', 'max:255'],
            'definition' => ['nullable', 'string', 'max:2000'],
            'parent_code' => ['nullable', 'string', 'max:64'],
            'attributes_json' => ['nullable', 'string', 'json'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function toDto(): SaveTerminologyConceptDto
    {
        $v = $this->validated();

        $attributes = null;
        if (isset($v['attributes_json']) && trim((string) $v['attributes_json']) !== '') {
            $decoded = json_decode((string) $v['attributes_json'], true);
            if (is_array($decoded)) {
                $attributes = $decoded;
            }
        }

        return new SaveTerminologyConceptDto(
            codeSystemId: (string) $v['code_system_id'],
            code: trim((string) $v['code']),
            display: trim((string) $v['display']),
            definition: isset($v['definition']) && trim((string) $v['definition']) !== ''
                ? trim((string) $v['definition'])
                : null,
            parentCode: isset($v['parent_code']) && trim((string) $v['parent_code']) !== ''
                ? trim((string) $v['parent_code'])
                : null,
            attributes: $attributes,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        );
    }
}
