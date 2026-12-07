<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Requests;

use App\Modules\IAM\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SyncRolePermissionsRequest extends FormRequest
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
        return [
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['uuid', Rule::exists(Permission::class, 'id')],
        ];
    }

    /**
     * @return list<string>
     */
    public function permissionIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_unique($this->validated('permission_ids', [])));

        return $ids;
    }
}
