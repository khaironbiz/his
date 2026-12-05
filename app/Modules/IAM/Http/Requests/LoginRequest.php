<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use App\Modules\IAM\Domain\DTOs\LoginDto;
use Illuminate\Foundation\Http\FormRequest;

final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:64'],
            'pin' => ['required', 'string', 'min:6', 'max:12'],
            'otp' => ['required', 'digits:6'],
        ];
    }

    public function toDto(): LoginDto
    {
        return new LoginDto(
            username: trim((string) $this->validated('username')),
            pin: (string) $this->validated('pin'),
            otp: (string) $this->validated('otp'),
            ipAddress: $this->ip(),
        );
    }
}
