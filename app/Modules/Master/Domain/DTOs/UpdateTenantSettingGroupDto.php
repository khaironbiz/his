<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\TenantSettingGroup;

final readonly class UpdateTenantSettingGroupDto
{
    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $clearSecrets
     */
    public function __construct(
        public TenantSettingGroup $group,
        public array $values,
        public array $clearSecrets = [],
    ) {}
}
