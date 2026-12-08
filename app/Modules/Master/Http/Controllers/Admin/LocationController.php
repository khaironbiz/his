<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\WardEncounterClass;
use App\Modules\Master\Http\Requests\StoreLocationRequest;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Services\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class LocationController extends Controller
{
    public function __construct(
        private readonly LocationService $locationService,
        private readonly InpatientRoomTariffReaderInterface $roomTariffReader,
    ) {}

    public function index(Request $request): View
    {
        $typeFilter = (string) $request->query('type', '');
        $orgFilter = (string) $request->query('organization_id', '');

        $locations = Location::query()
            ->with(['organization', 'parent'])
            ->withCount('children')
            ->when($typeFilter !== '', static fn ($q) => $q->where('physical_type', $typeFilter))
            ->when($orgFilter !== '', static fn ($q) => $q->where('organization_id', $orgFilter))
            ->orderBy('code')
            ->get();

        $tariffIds = $locations
            ->map(static fn (Location $loc): ?string => $loc->effectiveRoomTariffId())
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('master::admin.locations.index', [
            'locations' => $locations,
            'allLocations' => Location::query()->orderBy('code')->get(),
            'organizations' => Organization::query()->orderBy('name')->get(),
            'physicalTypes' => FhirLocationPhysicalType::cases(),
            'wardEncounterClasses' => WardEncounterClass::cases(),
            'operationalStatuses' => FhirLocationOperationalStatus::cases(),
            'roomTariffs' => $this->roomTariffReader->listActiveRoomTariffs(),
            'tariffMap' => $this->roomTariffReader->findRoomTariffsByIds($tariffIds),
            'typeFilter' => $typeFilter,
            'orgFilter' => $orgFilter,
        ]);
    }

    public function show(Location $location): View
    {
        $location->load([
            'organization',
            'parent',
            'serviceLocations.healthcareService.organization',
            'children' => static fn ($query) => $query
                ->with([
                    'organization',
                    'children' => static fn ($sub) => $sub->withCount('children')->orderBy('code'),
                ])
                ->withCount('children')
                ->orderBy('code'),
        ]);

        // Build breadcrumb ancestry (root -> ... -> parent)
        $ancestors = collect();
        $cursor = $location->parent;
        $visited = [$location->id];
        while ($cursor !== null && ! in_array($cursor->id, $visited, true)) {
            $visited[] = $cursor->id;
            $ancestors->prepend($cursor);
            $cursor = $cursor->parent()->first();
        }

        $suggestedChildType = match ($location->physical_type) {
            FhirLocationPhysicalType::SI => FhirLocationPhysicalType::BU,
            FhirLocationPhysicalType::BU => FhirLocationPhysicalType::LVL,
            FhirLocationPhysicalType::LVL => FhirLocationPhysicalType::WA,
            FhirLocationPhysicalType::WA => FhirLocationPhysicalType::RO,
            FhirLocationPhysicalType::RO, FhirLocationPhysicalType::BD => FhirLocationPhysicalType::BD,
            FhirLocationPhysicalType::AREA => FhirLocationPhysicalType::RO,
        };

        $effectiveRoom = $location->effectiveRoomLocation();
        $effectiveTariff = $effectiveRoom?->room_tariff_id !== null
            ? $this->roomTariffReader->findRoomTariff($effectiveRoom->room_tariff_id)
            : null;

        $childTariffIds = collect([$location->room_tariff_id, $effectiveRoom?->room_tariff_id])
            ->merge($location->children->map(static fn (Location $child): ?string => $child->room_tariff_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('master::admin.locations.show', [
            'location' => $location,
            'ancestors' => $ancestors,
            'allLocations' => Location::query()->orderBy('code')->get(['id', 'code', 'name', 'physical_type']),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'code', 'name']),
            'physicalTypes' => FhirLocationPhysicalType::cases(),
            'wardEncounterClasses' => WardEncounterClass::cases(),
            'operationalStatuses' => FhirLocationOperationalStatus::cases(),
            'suggestedChildType' => $suggestedChildType,
            'roomTariffs' => $this->roomTariffReader->listActiveRoomTariffs(),
            'effectiveRoom' => $effectiveRoom,
            'effectiveTariff' => $effectiveTariff,
            'tariffMap' => $this->roomTariffReader->findRoomTariffsByIds($childTariffIds),
        ]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $location = $this->locationService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return $this->redirectAfterSave(
            $request->input('return_to'),
            sprintf('Lokasi FHIR %s (%s) berhasil dibuat.', $location->name, $location->code),
        );
    }

    public function update(StoreLocationRequest $request, Location $location): RedirectResponse
    {
        $updated = $this->locationService->update(
            $location,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return $this->redirectAfterSave(
            $request->input('return_to'),
            sprintf('Lokasi FHIR %s (%s) berhasil diperbarui.', $updated->name, $updated->code),
        );
    }

    public function updateStatus(Request $request, Location $location): RedirectResponse
    {
        $validated = $request->validate([
            'operational_status' => ['required', Rule::enum(FhirLocationOperationalStatus::class)],
        ]);

        $status = FhirLocationOperationalStatus::from((string) $validated['operational_status']);
        $this->locationService->updateOperationalStatus($location, $status, actorUserId: $request->user()?->id);

        return $this->redirectAfterSave(
            $request->input('return_to'),
            sprintf('Status lokasi %s diperbarui menjadi %s.', $location->name, $status->labelId()),
        );
    }

    private function redirectAfterSave(mixed $returnTo, string $message): RedirectResponse
    {
        if (is_string($returnTo) && str_starts_with($returnTo, '/admin/master/locations')) {
            return redirect()->to($returnTo)->with('status', $message);
        }

        return redirect()
            ->route('admin.master.locations.index')
            ->with('status', $message);
    }

    public function fhirJson(Location $location): JsonResponse
    {
        return response()->json(
            $location->fhir_payload ?? ['resourceType' => 'Location', 'name' => $location->name],
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }
}
