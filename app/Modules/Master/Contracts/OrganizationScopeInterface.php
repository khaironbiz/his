<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

use App\Modules\Master\Models\OrganizationManager;
use Illuminate\Support\Collection;

/**
 * Cross-module contract for resolving which organizations a user is authorized to manage
 * based on active, effective `master.organization_managers` assignments and org subtree hierarchy.
 */
interface OrganizationScopeInterface
{
    public const CAPABILITY_SUB_ORGS = 'can_manage_sub_orgs';

    public const CAPABILITY_LOCATIONS = 'can_manage_locations';

    public const CAPABILITY_SCHEDULES = 'can_manage_schedules';

    public const CAPABILITY_STAFF = 'can_manage_staff';

    public const CAPABILITY_APPROVE_PR = 'can_approve_pr';

    /**
     * Return all organization UUIDs (directly assigned + all recursive descendants)
     * that the given user currently manages (optionally filtered by a capability flag).
     *
     * @return array<int, string>
     */
    public function managedOrganizationIds(string $userId, ?string $capability = null): array;

    /**
     * Return true when the user has an active, effective manager assignment covering `$organizationId`
     * (either directly or via an ancestor organization) with the optional capability enabled.
     */
    public function canManageOrganization(string $userId, string $organizationId, ?string $capability = null): bool;

    /**
     * Return all currently effective direct manager assignments for the user.
     *
     * @return Collection<int, OrganizationManager>
     */
    public function directAssignmentsForUser(string $userId): Collection;

    /**
     * Return true if the user has at least one currently effective organization manager assignment.
     */
    public function hasAnyActiveAssignment(string $userId): bool;
}
