<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class TenantSettingsUpdated
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<int, string>  $changedKeys
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $group,
        public readonly array $changedKeys,
        public readonly ?string $actorUserId = null,
    ) {}
}
