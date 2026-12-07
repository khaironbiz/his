<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveItemUomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'uom_name' => ['required', 'string', 'max:32'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'is_purchase_uom' => ['nullable', 'boolean'],
            'is_dispense_uom' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
