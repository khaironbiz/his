<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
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
    ) {}

    public function index(Request $request): View
    {
        $typeFilter = (string) $request->query('type', '');
        $orgFilter = (string) $request->query('organization_id', '');

        $locations = Location::query()
            ->with(['organization', 'parent'])
            ->when($typeFilter !== '', static fn ($q) => $q->where('physical_type', $typeFilter))
            ->when($orgFilter !== '', static fn ($q) => $q->where('organization_id', $orgFilter))
            ->orderBy('code')
            ->get();

        return view('master::admin.locations.index', [
            'locations' => $locations,
            'allLocations' => Location::query()->orderBy('code')->get(),
            'organizations' => Organization::query()->orderBy('name')->get(),
            'physicalTypes' => FhirLocationPhysicalType::cases(),
            'operationalStatuses' => FhirLocationOperationalStatus::cases(),
            'typeFilter' => $typeFilter,
            'orgFilter' => $orgFilter,
        ]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $location = $this->locationService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.locations.index')
            ->with('status', sprintf('Lokasi FHIR %s (%s) berhasil dibuat.', $location->name, $location->code));
    }

    public function update(StoreLocationRequest $request, Location $location): RedirectResponse
    {
        $updated = $this->locationService->update(
            $location,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.locations.index')
            ->with('status', sprintf('Lokasi FHIR %s (%s) berhasil diperbarui.', $updated->name, $updated->code));
    }

    public function updateStatus(Request $request, Location $location): RedirectResponse
    {
        $validated = $request->validate([
            'operational_status' => ['required', Rule::enum(FhirLocationOperationalStatus::class)],
        ]);

        $status = FhirLocationOperationalStatus::from((string) $validated['operational_status']);
        $this->locationService->updateOperationalStatus($location, $status, actorUserId: $request->user()?->id);

        return redirect()
            ->route('admin.master.locations.index')
            ->with('status', sprintf('Status lokasi %s diperbarui menjadi %s.', $location->name, $status->labelId()));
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
