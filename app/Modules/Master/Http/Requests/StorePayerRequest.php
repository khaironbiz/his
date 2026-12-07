<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SavePayerDto;
use App\Modules\Master\Domain\Enums\PayerType;
use App\Modules\Master\Models\Payer;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge([
                'code' => strtoupper(trim($this->input('code'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var Payer|null $current */
        $current = $this->route('payer');

        return [
            'code' => [
                'required',
                'string',
                'max:48',
                Rule::unique(Payer::class, 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($current?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', Rule::enum(PayerType::class)],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function toDto(): SavePayerDto
    {
        $v = $this->validated();

        return new SavePayerDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            type: PayerType::from((string) $v['type']),
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        );
    }
}
