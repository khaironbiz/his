<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SwitchActiveRoleRequest extends FormRequest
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
            'role_code' => ['required', 'string', 'max:50'],
        ];
    }

    public function roleCode(): string
    {
        return (string) $this->validated('role_code');
    }
}
