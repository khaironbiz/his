<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Contracts\BedBoardLookupInterface;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use Illuminate\Support\Collection;

final class BedBoardLookupService implements BedBoardLookupInterface
{
    public function listActiveWards(): Collection
    {
        return Location::query()
            ->with(['parent.parent', 'organization'])
            ->where('fhir_status', 'active')
            ->where('physical_type', FhirLocationPhysicalType::WA->value)
            ->orderBy('name')
            ->orderBy('code')
            ->get();
    }

    public function listWardsWithRoomsAndBeds(?string $wardId = null): Collection
    {
        $query = Location::query()
            ->with([
                'parent.parent',
                'organization',
                'children' => static function ($roomQuery): void {
                    $roomQuery
                        ->where('fhir_status', 'active')
                        ->whereIn('physical_type', [
                            FhirLocationPhysicalType::RO->value,
                            FhirLocationPhysicalType::BD->value,
                        ])
                        ->orderBy('code')
                        ->orderBy('name')
                        ->with([
                            'children' => static function ($bedQuery): void {
                                $bedQuery
                                    ->where('fhir_status', 'active')
                                    ->where('physical_type', FhirLocationPhysicalType::BD->value)
                                    ->orderBy('code')
                                    ->orderBy('name');
                            },
                        ]);
                },
            ])
            ->where('fhir_status', 'active')
            ->where('physical_type', FhirLocationPhysicalType::WA->value)
            ->orderBy('name')
            ->orderBy('code');

        if ($wardId !== null && $wardId !== '') {
            $query->whereKey($wardId);
        }

        return $query->get();
    }
}
