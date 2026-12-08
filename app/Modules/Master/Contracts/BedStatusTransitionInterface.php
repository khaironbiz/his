<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

use App\Modules\Master\Models\Location;

interface BedStatusTransitionInterface
{
    /**
     * Menandai bed yang sedang dalam status Pembersihan (Housekeeping / H)
     * menjadi Tersedia (Unoccupied / U) secara atomik.
     */
    public function markHousekeepingBedReady(string $bedLocationId, ?string $actorUserId = null): Location;
}
