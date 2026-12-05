<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use App\Modules\IAM\Domain\DTOs\CreateUserDto;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreUserRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:160'],
            'email' => [
                'required',
                'email',
                'max:180',
                Rule::unique(User::class, 'email')->where('tenant_id', $tenantId),
            ],
            'username' => [
                'required',
                'string',
                'alpha_dash',
                'max:64',
                Rule::unique(User::class, 'username')->where('tenant_id', $tenantId),
            ],
            'pin' => ['required', 'digits_between:6,12'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => [
                'uuid',
                Rule::exists(Role::class, 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    public function toDto(): CreateUserDto
    {
        return new CreateUserDto(
            name: trim((string) $this->validated('name')),
            email: strtolower(trim((string) $this->validated('email'))),
            username: strtolower(trim((string) $this->validated('username'))),
            pin: (string) $this->validated('pin'),
            roleIds: array_values($this->validated('role_ids', [])),
        );
    }
}
