<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\UpdateTenantSettingGroupDto;
use App\Modules\Master\Domain\Enums\TenantSettingGroup;
use App\Modules\Master\Services\TenantSettingRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

final class UpdateTenantSettingGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hasRole('admin');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $group = $this->resolveEditableGroup();

        return app(TenantSettingRegistry::class)->validationRulesForGroup($group);
    }

    public function resolveEditableGroup(): TenantSettingGroup
    {
        $groupParam = (string) $this->route('group');
        $group = TenantSettingGroup::tryFrom($groupParam);

        if ($group === null || $group->isReadOnly()) {
            throw ValidationException::withMessages([
                'group' => 'Grup pengaturan tidak valid atau bersifat hanya-baca (terkunci oleh sistem).',
            ]);
        }

        return $group;
    }

    public function toDto(): UpdateTenantSettingGroupDto
    {
        $group = $this->resolveEditableGroup();
        $registry = app(TenantSettingRegistry::class);
        $rawValues = (array) $this->input('values', []);

        $mappedValues = [];

        // Preserve any raw system-locked key attempts so the service guard explicitly rejects them.
        foreach (array_keys($rawValues) as $rawKey) {
            if ($registry->isSystemLockedKey((string) $rawKey)) {
                $mappedValues[(string) $rawKey] = $rawValues[$rawKey];
            }
        }

        foreach ($registry->forGroup($group) as $definition) {
            $fieldName = TenantSettingRegistry::formFieldName($definition->key);
            if (array_key_exists($fieldName, $rawValues)) {
                $mappedValues[$definition->key] = $rawValues[$fieldName];
            } elseif (array_key_exists($definition->key, $rawValues)) {
                $mappedValues[$definition->key] = $rawValues[$definition->key];
            }
        }

        $clearSecrets = array_values(array_filter(
            array_map('strval', (array) $this->input('clear_secrets', [])),
            static fn (string $k): bool => $k !== '',
        ));

        return new UpdateTenantSettingGroupDto(
            group: $group,
            values: $mappedValues,
            clearSecrets: $clearSecrets,
        );
    }
}
