<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

/**
 * Read-only cross-module lookup for linked Practitioner records by IAM user IDs.
 */
interface PractitionerLookupInterface
{
    /**
     * Return a map keyed by `user_id` containing lightweight read-only practitioner summaries.
     *
     * @param  list<string>  $userIds
     * @return array<string, array{
     *     id: string,
     *     full_name: string,
     *     profession_name: ?string,
     *     specialty: ?string,
     *     is_active: bool
     * }>
     */
    public function mapByUserIds(array $userIds): array;
}
