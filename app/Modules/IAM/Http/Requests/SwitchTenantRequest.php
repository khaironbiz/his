<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SwitchTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'uuid'],
        ];
    }

    public function tenantId(): string
    {
        return (string) $this->validated('tenant_id');
    }
}
