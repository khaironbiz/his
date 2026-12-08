<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\OrgManager;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\WardEncounterClass;
use App\Modules\Master\Http\Requests\StoreLocationRequest;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Services\LocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class LocationController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
        private readonly LocationService $locationService,
        private readonly InpatientRoomTariffReaderInterface $roomTariffReader,
    ) {}

    public function index(Request $request): View
    {
        $userId = (string) $request->user()?->id;
        $managedIds = $this->organizationScope->managedOrganizationIds($userId, OrganizationScopeInterface::CAPABILITY_LOCATIONS);

        $locations = $managedIds === []
            ? collect()
            : Location::query()
                ->whereIn('organization_id', $managedIds)
                ->with(['organization', 'parent'])
                ->orderBy('code')
                ->get();

        $organizations = $managedIds === []
            ? collect()
            : Organization::query()
                ->whereIn('id', $managedIds)
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name']);

        $tariffIds = $locations
            ->map(static fn (Location $loc): ?string => $loc->effectiveRoomTariffId())
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('master::org_manager.locations.index', [
            'locations' => $locations,
            'organizations' => $organizations,
            'physicalTypes' => FhirLocationPhysicalType::cases(),
            'wardEncounterClasses' => WardEncounterClass::cases(),
            'operationalStatuses' => FhirLocationOperationalStatus::cases(),
            'roomTariffs' => $this->roomTariffReader->listActiveRoomTariffs(),
            'tariffMap' => $this->roomTariffReader->findRoomTariffsByIds($tariffIds),
        ]);
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $dto = $request->toDto();

        $targetOrgId = $dto->organizationId;
        if ($targetOrgId === null && $dto->parentId !== null) {
            $targetOrgId = Location::query()->whereKey($dto->parentId)->value('organization_id');
        }

        abort_if(
            $targetOrgId === null
            || ! $this->organizationScope->canManageOrganization($userId, (string) $targetOrgId, OrganizationScopeInterface::CAPABILITY_LOCATIONS),
            403,
            'Anda hanya dapat menambahkan lokasi di bawah organisasi yang menjadi cakupan kelola lokasi Anda.'
        );

        $location = $this->locationService->create($dto, actorUserId: $userId);

        return redirect()
            ->route('org_manager.locations.index')
            ->with('status', sprintf('Lokasi %s (%s) berhasil dibuat.', $location->name, $location->code));
    }

    public function update(StoreLocationRequest $request, Location $location): RedirectResponse
    {
        $userId = (string) $request->user()?->id;

        abort_if(
            $location->organization_id === null
            || ! $this->organizationScope->canManageOrganization($userId, $location->organization_id, OrganizationScopeInterface::CAPABILITY_LOCATIONS),
            403,
            'Lokasi ini berada di luar cakupan pengelolaan Anda.'
        );

        $dto = $request->toDto();
        $targetOrgId = $dto->organizationId ?? $location->organization_id;

        abort_unless(
            $this->organizationScope->canManageOrganization($userId, (string) $targetOrgId, OrganizationScopeInterface::CAPABILITY_LOCATIONS),
            403,
            'Organisasi tujuan lokasi berada di luar cakupan pengelolaan Anda.'
        );

        $updated = $this->locationService->update($location, $dto, actorUserId: $userId);

        return redirect()
            ->route('org_manager.locations.index')
            ->with('status', sprintf('Lokasi %s (%s) berhasil diperbarui.', $updated->name, $updated->code));
    }

    public function updateStatus(Request $request, Location $location): RedirectResponse
    {
        $userId = (string) $request->user()?->id;

        abort_if(
            $location->organization_id === null
            || ! $this->organizationScope->canManageOrganization($userId, $location->organization_id, OrganizationScopeInterface::CAPABILITY_LOCATIONS),
            403,
            'Lokasi ini berada di luar cakupan pengelolaan Anda.'
        );

        $validated = $request->validate([
            'operational_status' => ['required', Rule::enum(FhirLocationOperationalStatus::class)],
        ]);

        $status = FhirLocationOperationalStatus::from((string) $validated['operational_status']);
        $updated = $this->locationService->updateOperationalStatus($location, $status, actorUserId: $userId);

        return redirect()
            ->route('org_manager.locations.index')
            ->with('status', sprintf(
                'Status operasional %s diperbarui menjadi %s.',
                $updated->name,
                $status->labelId(),
            ));
    }
}
