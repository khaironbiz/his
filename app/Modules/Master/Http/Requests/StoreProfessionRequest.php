<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveProfessionDto;
use App\Modules\Master\Models\Profession;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProfessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('code'))) {
            $merged['code'] = strtoupper(trim($this->input('code')));
        }

        if (is_string($this->input('name'))) {
            $merged['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('fhir_code'))) {
            $trimmed = trim($this->input('fhir_code'));
            $merged['fhir_code'] = $trimmed === '' ? null : $trimmed;
        }

        if (is_string($this->input('description'))) {
            $trimmed = trim($this->input('description'));
            $merged['description'] = $trimmed === '' ? null : $trimmed;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var Profession|null $current */
        $current = $this->route('profession');

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique(Profession::class, 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($current?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'is_clinical' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'fhir_code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toDto(): SaveProfessionDto
    {
        $v = $this->validated();

        return new SaveProfessionDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            isClinical: array_key_exists('is_clinical', $v) ? (bool) $v['is_clinical'] : true,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
            fhirCode: isset($v['fhir_code']) && trim((string) $v['fhir_code']) !== '' ? trim((string) $v['fhir_code']) : null,
            description: isset($v['description']) && trim((string) $v['description']) !== '' ? trim((string) $v['description']) : null,
        );
    }
}
