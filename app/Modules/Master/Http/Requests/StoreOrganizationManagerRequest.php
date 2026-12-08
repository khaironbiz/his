<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\DTOs\SaveOrganizationManagerDto;
use App\Modules\Master\Domain\Enums\OrganizationManagerRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreOrganizationManagerRequest extends FormRequest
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
        return [
            'user_id' => ['required', 'uuid', Rule::exists(User::class, 'id')],
            'role_title' => ['required', Rule::enum(OrganizationManagerRole::class)],
            'custom_title' => ['nullable', 'string', 'max:120'],
            'is_primary' => ['nullable', 'boolean'],
            'can_manage_sub_orgs' => ['nullable', 'boolean'],
            'can_manage_locations' => ['nullable', 'boolean'],
            'can_manage_schedules' => ['nullable', 'boolean'],
            'can_manage_staff' => ['nullable', 'boolean'],
            'can_approve_pr' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function toDto(): SaveOrganizationManagerDto
    {
        return new SaveOrganizationManagerDto(
            userId: (string) $this->string('user_id')->trim(),
            roleTitle: OrganizationManagerRole::from((string) $this->string('role_title')),
            customTitle: $this->filled('custom_title') ? $this->string('custom_title')->trim()->toString() : null,
            isPrimary: $this->boolean('is_primary', false),
            canManageSubOrgs: $this->boolean('can_manage_sub_orgs', false),
            canManageLocations: $this->boolean('can_manage_locations', false),
            canManageSchedules: $this->boolean('can_manage_schedules', false),
            canManageStaff: $this->boolean('can_manage_staff', false),
            canApprovePr: $this->boolean('can_approve_pr', false),
            effectiveFrom: $this->filled('effective_from') ? $this->string('effective_from')->trim()->toString() : null,
            effectiveTo: $this->filled('effective_to') ? $this->string('effective_to')->trim()->toString() : null,
            isActive: $this->boolean('is_active', true),
            notes: $this->filled('notes') ? $this->string('notes')->trim()->toString() : null,
        );
    }
}
