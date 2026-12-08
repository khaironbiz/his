<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\OrganizationManager;
use Illuminate\Support\Collection;

final class OrganizationScopeService implements OrganizationScopeInterface
{
    /**
     * @var array<int, string>
     */
    private const ALLOWED_CAPABILITIES = [
        self::CAPABILITY_SUB_ORGS,
        self::CAPABILITY_LOCATIONS,
        self::CAPABILITY_SCHEDULES,
        self::CAPABILITY_STAFF,
        self::CAPABILITY_APPROVE_PR,
    ];

    /**
     * {@inheritDoc}
     */
    public function managedOrganizationIds(string $userId, ?string $capability = null): array
    {
        $query = OrganizationManager::query()
            ->currentlyEffective()
            ->where('user_id', $userId);

        if ($capability !== null && in_array($capability, self::ALLOWED_CAPABILITIES, true)) {
            $query->where($capability, true);
        }

        $rootOrgIds = $query
            ->pluck('organization_id')
            ->filter(static fn (mixed $id): bool => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        if ($rootOrgIds === []) {
            return [];
        }

        // Load all tenant organizations once (small tree) and expand descendants via BFS.
        /** @var Collection<int, Organization> $allOrgs */
        $allOrgs = Organization::query()->get(['id', 'parent_id']);

        /** @var array<string, array<int, string>> $childrenByParent */
        $childrenByParent = [];
        foreach ($allOrgs as $org) {
            if ($org->parent_id !== null) {
                $childrenByParent[$org->parent_id][] = $org->id;
            }
        }

        $managed = [];
        $queue = $rootOrgIds;
        while ($queue !== []) {
            $current = array_shift($queue);
            if ($current === null || isset($managed[$current])) {
                continue;
            }
            $managed[$current] = true;
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (! isset($managed[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        return array_keys($managed);
    }

    public function canManageOrganization(string $userId, string $organizationId, ?string $capability = null): bool
    {
        return in_array($organizationId, $this->managedOrganizationIds($userId, $capability), true);
    }

    /**
     * {@inheritDoc}
     */
    public function directAssignmentsForUser(string $userId): Collection
    {
        return OrganizationManager::query()
            ->currentlyEffective()
            ->where('user_id', $userId)
            ->with('organization')
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->get();
    }

    public function hasAnyActiveAssignment(string $userId): bool
    {
        return OrganizationManager::query()
            ->currentlyEffective()
            ->where('user_id', $userId)
            ->exists();
    }
}
