<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveHealthcareServiceLocationDto;
use App\Modules\Master\Domain\Enums\HealthcareServiceLocationRole;
use App\Modules\Master\Models\HealthcareServiceLocation;
use App\Modules\Master\Models\Location;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveHealthcareServiceLocationRequest extends FormRequest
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
        /** @var HealthcareServiceLocation|null $existing */
        $existing = $this->route('serviceLocation');

        return [
            'location_id' => $existing === null
                ? ['required', 'uuid', Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId)]
                : ['nullable', 'uuid', Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId)],
            'location_role' => ['required', Rule::enum(HealthcareServiceLocationRole::class)],
            'is_primary' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toDto(): SaveHealthcareServiceLocationDto
    {
        $v = $this->validated();
        /** @var HealthcareServiceLocation|null $existing */
        $existing = $this->route('serviceLocation');

        return new SaveHealthcareServiceLocationDto(
            locationId: (string) ($v['location_id'] ?? $existing?->location_id ?? ''),
            locationRole: HealthcareServiceLocationRole::from((string) $v['location_role']),
            isPrimary: (bool) ($v['is_primary'] ?? false),
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
            sortOrder: isset($v['sort_order']) ? (int) $v['sort_order'] : 0,
            effectiveFrom: isset($v['effective_from']) && trim((string) $v['effective_from']) !== '' ? trim((string) $v['effective_from']) : null,
            effectiveTo: isset($v['effective_to']) && trim((string) $v['effective_to']) !== '' ? trim((string) $v['effective_to']) : null,
            notes: isset($v['notes']) && trim((string) $v['notes']) !== '' ? trim((string) $v['notes']) : null,
        );
    }
}
