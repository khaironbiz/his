<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class OrganizationManagerAssigned
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $organizationId,
        public readonly string $userId,
        public readonly string $managerId,
    ) {}
}
