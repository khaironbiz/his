<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Contracts\PractitionerLookupInterface;
use App\Modules\Master\Models\Practitioner;

final class PractitionerLookupService implements PractitionerLookupInterface
{
    /**
     * {@inheritDoc}
     */
    public function mapByUserIds(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(
            $userIds,
            static fn ($id): bool => is_string($id) && $id !== '',
        )));

        if ($ids === []) {
            return [];
        }

        $practitioners = Practitioner::query()
            ->with('profession:id,name')
            ->whereIn('user_id', $ids)
            ->orderByDesc('is_active')
            ->get(['id', 'user_id', 'profession_id', 'full_name', 'specialty', 'is_active']);

        $mapped = [];
        foreach ($practitioners as $practitioner) {
            if (! is_string($practitioner->user_id) || isset($mapped[$practitioner->user_id])) {
                continue;
            }

            $mapped[$practitioner->user_id] = [
                'id' => $practitioner->id,
                'full_name' => $practitioner->full_name,
                'profession_name' => $practitioner->profession?->name,
                'specialty' => $practitioner->specialty,
                'is_active' => (bool) $practitioner->is_active,
            ];
        }

        return $mapped;
    }
}
