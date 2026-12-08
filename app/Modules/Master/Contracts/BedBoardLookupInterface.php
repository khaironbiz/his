<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

use App\Modules\Master\Models\Location;
use Illuminate\Support\Collection;

interface BedBoardLookupInterface
{
    /**
     * Daftar seluruh bangsal / ward aktif (`physical_type = 'wa'`) untuk filter Bed Board.
     *
     * @return Collection<int, Location>
     */
    public function listActiveWards(): Collection;

    /**
     * Hierarki aktif Ward (`wa`) -> Room (`ro`) -> Bed (`bd`) (termasuk bed yang langsung
     * berada di bawah Ward bila tidak dibungkus Room).
     *
     * @return Collection<int, Location>
     */
    public function listWardsWithRoomsAndBeds(?string $wardId = null): Collection;
}
