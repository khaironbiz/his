<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\IAM\Models\User;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkPractitionerUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();

        return [
            'user_id' => [
                'nullable',
                'uuid',
                Rule::exists(User::class, 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }
}
