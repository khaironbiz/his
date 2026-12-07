<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use App\Modules\IAM\Models\Role;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SyncUserRolesRequest extends FormRequest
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

        return [
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => [
                'uuid',
                Rule::exists(Role::class, 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function roleIds(): array
    {
        return array_values(array_unique(array_map(
            static fn ($id): string => (string) $id,
            $this->validated('role_ids', []),
        )));
    }
}
