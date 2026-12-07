<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use App\Modules\IAM\Domain\DTOs\UpdateUserDto;
use App\Modules\IAM\Models\User;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends FormRequest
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
        $routeUser = $this->route('user');
        $targetUserId = $routeUser instanceof User ? $routeUser->id : (is_string($routeUser) ? $routeUser : null);

        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => [
                'required',
                'email',
                'max:180',
                Rule::unique(User::class, 'email')
                    ->where('tenant_id', $tenantId)
                    ->ignore($targetUserId),
            ],
            'username' => [
                'required',
                'string',
                'alpha_dash',
                'max:64',
                Rule::unique(User::class, 'username')
                    ->where('tenant_id', $tenantId)
                    ->ignore($targetUserId),
            ],
        ];
    }

    public function toDto(): UpdateUserDto
    {
        return new UpdateUserDto(
            name: trim((string) $this->validated('name')),
            email: strtolower(trim((string) $this->validated('email'))),
            username: strtolower(trim((string) $this->validated('username'))),
        );
    }
}
