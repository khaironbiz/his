<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Contracts\BedStatusTransitionInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BedStatusTransitionService implements BedStatusTransitionInterface
{
    public function __construct(
        private readonly LocationService $locationService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function markHousekeepingBedReady(string $bedLocationId, ?string $actorUserId = null): Location
    {
        return DB::transaction(function () use ($bedLocationId, $actorUserId): Location {
            /** @var Location|null $location */
            $location = Location::query()
                ->with(['parent', 'organization'])
                ->whereKey($bedLocationId)
                ->lockForUpdate()
                ->first();

            if ($location === null || $location->fhir_status !== 'active') {
                throw ValidationException::withMessages([
                    'bed_id' => 'Lokasi bed tidak ditemukan atau tidak aktif.',
                ]);
            }

            if ($location->physical_type !== FhirLocationPhysicalType::BD) {
                throw ValidationException::withMessages([
                    'bed_id' => 'Aksi ini hanya berlaku untuk lokasi bertipe Tempat Tidur (Bed).',
                ]);
            }

            if ($location->operational_status !== FhirLocationOperationalStatus::HOUSEKEEPING) {
                throw ValidationException::withMessages([
                    'bed_id' => 'Hanya bed dengan status Pembersihan (Housekeeping / H) yang dapat ditandai siap pakai.',
                ]);
            }

            return $this->locationService->updateOperationalStatus(
                location: $location,
                operationalStatus: FhirLocationOperationalStatus::UNOCCUPIED,
                actorUserId: $actorUserId,
            );
        });
    }
}
