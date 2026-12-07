<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SavePayerPlanDto;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\PayerPlan;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePayerPlanRequest extends FormRequest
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
        /** @var Payer|null $payer */
        $payer = $this->route('payer');
        /** @var PayerPlan|null $currentPlan */
        $currentPlan = $this->route('payerPlan');
        $payerId = $payer?->id ?? $currentPlan?->payer_id;

        return [
            'class_name' => [
                'required',
                'string',
                'max:64',
                Rule::unique(PayerPlan::class, 'class_name')
                    ->where('tenant_id', $tenantId)
                    ->where('payer_id', $payerId)
                    ->ignore($currentPlan?->id),
            ],
            'coverage_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'copay_amount' => ['nullable', 'numeric', 'min:0'],
            'plafon_amount' => ['nullable', 'numeric', 'min:0'],
            'requires_sep' => ['nullable', 'boolean'],
            'requires_referral' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function toDto(): SavePayerPlanDto
    {
        $v = $this->validated();

        $rules = [];

        if (isset($v['coverage_percent']) && $v['coverage_percent'] !== '') {
            $rules['coverage_percent'] = round((float) $v['coverage_percent'], 2);
        }

        if (isset($v['copay_amount']) && $v['copay_amount'] !== '') {
            $rules['copay_amount'] = round((float) $v['copay_amount'], 2);
        }

        if (isset($v['plafon_amount']) && $v['plafon_amount'] !== '') {
            $rules['plafon_amount'] = round((float) $v['plafon_amount'], 2);
        }

        if (! empty($v['requires_sep'])) {
            $rules['requires_sep'] = true;
        }

        if (! empty($v['requires_referral'])) {
            $rules['requires_referral'] = true;
        }

        if (isset($v['notes']) && trim((string) $v['notes']) !== '') {
            $rules['notes'] = trim((string) $v['notes']);
        }

        return new SavePayerPlanDto(
            className: trim((string) $v['class_name']),
            coverageRules: $rules !== [] ? $rules : null,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        );
    }
}
