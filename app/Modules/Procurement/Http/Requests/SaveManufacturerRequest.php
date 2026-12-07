<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Domain\Enums\ManufacturerType;
use App\Modules\Procurement\Models\Manufacturer;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveManufacturerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Manufacturer|null $manufacturer */
        $manufacturer = $this->route('manufacturer');

        $uniqueCode = Rule::unique(Manufacturer::class, 'code')
            ->where('tenant_id', TenantContext::id());

        if ($manufacturer !== null) {
            $uniqueCode->ignore($manufacturer->id);
        }

        return [
            'code' => ['required', 'string', 'max:48', $uniqueCode],
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'string', Rule::in(ManufacturerType::values())],
            'satusehat_org_id' => ['nullable', 'string', 'max:64'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'country' => ['nullable', 'string', 'max:64'],
            'bpom_code' => ['nullable', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
