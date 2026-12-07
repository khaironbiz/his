<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveCodeSystemDto;
use App\Modules\Master\Models\CodeSystem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCodeSystemRequest extends FormRequest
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

        if (is_string($this->input('uri'))) {
            $merged['uri'] = trim($this->input('uri'));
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
        /** @var CodeSystem|null $current */
        $current = $this->route('codeSystem');

        return [
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique(CodeSystem::class, 'code')->ignore($current?->id),
            ],
            'uri' => [
                'required',
                'string',
                'max:255',
                Rule::unique(CodeSystem::class, 'uri')->ignore($current?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toDto(): SaveCodeSystemDto
    {
        $v = $this->validated();

        return new SaveCodeSystemDto(
            code: strtoupper(trim((string) $v['code'])),
            uri: trim((string) $v['uri']),
            name: trim((string) $v['name']),
            description: isset($v['description']) && trim((string) $v['description']) !== ''
                ? trim((string) $v['description'])
                : null,
        );
    }
}
