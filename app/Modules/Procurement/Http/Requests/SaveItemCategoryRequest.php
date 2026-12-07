<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Models\ItemCategory;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveItemCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var ItemCategory|null $category */
        $category = $this->route('itemCategory');

        $codeUnique = Rule::unique(ItemCategory::class, 'code')
            ->where('tenant_id', $tenantId);

        if ($category instanceof ItemCategory) {
            $codeUnique->ignore($category->id);
        }

        return [
            'code' => ['required', 'string', 'max:48', $codeUnique],
            'name' => ['required', 'string', 'max:120'],
            'sku_prefix' => ['nullable', 'string', 'max:16', 'alpha_num'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
