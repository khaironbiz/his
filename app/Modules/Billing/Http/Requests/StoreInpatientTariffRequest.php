<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Domain\DTOs\SaveInpatientTariffDto;
use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Billing\Models\Tariff;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreInpatientTariffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var Tariff|null $current */
        $current = $this->route('tariff');

        return [
            'code' => [
                'required',
                'string',
                'max:48',
                Rule::unique(Tariff::class, 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($current?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'care_class' => ['required', Rule::enum(InpatientCareClass::class)],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function toDto(): SaveInpatientTariffDto
    {
        $v = $this->validated();

        return new SaveInpatientTariffDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            careClass: InpatientCareClass::from((string) $v['care_class']),
            amount: (float) $v['amount'],
            effectiveFrom: $v['effective_from'] ?? null,
            effectiveTo: $v['effective_to'] ?? null,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        );
    }
}
