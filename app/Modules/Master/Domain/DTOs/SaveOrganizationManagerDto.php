<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\DTOs;

use App\Modules\Master\Domain\Enums\OrganizationManagerRole;

final readonly class SaveOrganizationManagerDto
{
    public function __construct(
        public string $userId,
        public OrganizationManagerRole $roleTitle,
        public ?string $customTitle = null,
        public bool $isPrimary = false,
        public bool $canManageSubOrgs = true,
        public bool $canManageLocations = true,
        public bool $canManageSchedules = true,
        public bool $canManageStaff = true,
        public bool $canApprovePr = false,
        public ?string $effectiveFrom = null,
        public ?string $effectiveTo = null,
        public bool $isActive = true,
        public ?string $notes = null,
    ) {}
}
