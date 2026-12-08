<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\TenantSettingGroup;
use App\Modules\Master\Domain\Enums\TenantSettingValueType;

final readonly class SettingDefinitionDto
{
    /**
     * @param  array<int, mixed>  $rules
     * @param  array<string, string>  $options
     */
    public function __construct(
        public string $key,
        public TenantSettingGroup $group,
        public string $label,
        public string $description,
        public TenantSettingValueType $type,
        public mixed $default,
        public array $rules = [],
        public array $options = [],
        public bool $isSecret = false,
        public bool $isSystemLocked = false,
        public ?string $placeholder = null,
        public ?string $unit = null,
        public ?string $configFallbackKey = null,
        public ?string $tenantAttributeFallback = null,
        public ?string $legacyTenantSettingsPath = null,
    ) {}
}
