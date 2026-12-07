<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use App\Modules\IAM\Domain\DTOs\SavePermissionDto;
use App\Modules\IAM\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StorePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $name = is_string($this->input('name')) ? strtolower(trim($this->input('name'))) : '';
        $module = is_string($this->input('module')) ? strtolower(trim($this->input('module'))) : '';

        if ($module === '' && $name !== '' && str_contains($name, '.')) {
            $module = explode('.', $name, 2)[0];
        }

        $this->merge([
            'name' => $name,
            'module' => $module,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Permission|null $current */
        $current = $this->route('permission');

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9_]+\.[a-z0-9_]+\.[a-z0-9_]+$/',
                Rule::unique(Permission::class, 'name')->ignore($current?->id),
            ],
            'module' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'Format nama permission wajib `module.resource.action` (huruf kecil, angka, underscore).',
            'module.regex' => 'Nama modul hanya boleh berisi huruf kecil, angka, dan underscore.',
        ];
    }

    public function toDto(): SavePermissionDto
    {
        $v = $this->validated();

        return new SavePermissionDto(
            name: (string) $v['name'],
            module: (string) $v['module'],
            description: isset($v['description']) && trim((string) $v['description']) !== ''
                ? trim((string) $v['description'])
                : null,
        );
    }
}
