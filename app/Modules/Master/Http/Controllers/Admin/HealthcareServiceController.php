<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceType;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\HealthcareServiceLocationRole;
use App\Modules\Master\Http\Requests\StoreHealthcareServiceRequest;
use App\Modules\Master\Http\Requests\UpdateHealthcareServiceHoursRequest;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Services\HealthcareServiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class HealthcareServiceController extends Controller
{
    public function __construct(
        private readonly HealthcareServiceService $healthcareServiceService,
    ) {}

    public function index(Request $request): View
    {
        $selectedCategory = is_string($request->query('category')) ? trim($request->query('category')) : '';
        $selectedOrganization = is_string($request->query('organization_id')) ? trim($request->query('organization_id')) : '';
        $selectedStatus = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $services = HealthcareService::query()
            ->with([
                'organization',
                'locations',
                'serviceLocations.location',
            ])
            ->withCount('practitionerRoles')
            ->when(
                $selectedCategory !== '' && FhirHealthcareServiceCategory::tryFrom($selectedCategory) !== null,
                static fn ($query) => $query->where('category', $selectedCategory),
            )
            ->when(
                $selectedOrganization !== '',
                static fn ($query) => $query->where('organization_id', $selectedOrganization),
            )
            ->when($selectedStatus === 'active', static fn ($query) => $query->where('is_active', true))
            ->when($selectedStatus === 'inactive', static fn ($query) => $query->where('is_active', false))
            ->when(
                $selectedStatus === 'no_location',
                static fn ($query) => $query->whereDoesntHave('serviceLocations', static fn ($q) => $q->where('is_active', true)),
            )
            ->when(
                $search !== '',
                static function ($query) use ($search): void {
                    $like = '%'.strtolower($search).'%';
                    $query->where(static function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(code) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(specialty_display, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(bpjs_poli_code, \'\')) LIKE ?', [$like]);
                    });
                },
            )
            ->orderBy('category')
            ->orderBy('code')
            ->get();

        $allCounts = HealthcareService::query()
            ->withCount(['serviceLocations as active_locations_count' => static fn ($q) => $q->where('is_active', true)])
            ->get(['id', 'is_active', 'appointment_required']);

        $assignableLocations = Location::query()
            ->with(['parent', 'organization'])
            ->where('fhir_status', 'active')
            ->where('physical_type', '!=', FhirLocationPhysicalType::BD->value)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'physical_type', 'parent_id', 'organization_id']);

        return view('master::admin.healthcare_services.index', [
            'services' => $services,
            'organizations' => Organization::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'locations' => $assignableLocations,
            'categories' => FhirHealthcareServiceCategory::cases(),
            'serviceTypes' => FhirHealthcareServiceType::cases(),
            'selectedCategory' => $selectedCategory,
            'selectedOrganization' => $selectedOrganization,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'stats' => [
                'total' => $allCounts->count(),
                'active' => $allCounts->where('is_active', true)->count(),
                'without_location' => $allCounts->where('active_locations_count', 0)->count(),
                'appointment_required' => $allCounts->where('appointment_required', true)->count(),
            ],
        ]);
    }

    public function show(Request $request, HealthcareService $healthcareService): View
    {
        $healthcareService->load([
            'organization',
            'serviceLocations.location.parent',
            'serviceLocations.location.organization',
            'practitionerRoles.practitioner.profession',
            'practitionerRoles.organization',
            'practitionerRoles.schedules.location',
        ]);

        $mappedLocationIds = $healthcareService->serviceLocations->pluck('location_id')->all();

        $availableLocations = Location::query()
            ->with(['parent', 'organization'])
            ->where('fhir_status', 'active')
            ->where('physical_type', '!=', FhirLocationPhysicalType::BD->value)
            ->when($mappedLocationIds !== [], static fn ($q) => $q->whereNotIn('id', $mappedLocationIds))
            ->orderBy('code')
            ->get();

        $nonBedPhysicalTypes = array_values(array_filter(
            FhirLocationPhysicalType::cases(),
            static fn (FhirLocationPhysicalType $t): bool => $t !== FhirLocationPhysicalType::BD,
        ));

        $activeTab = is_string($request->query('tab')) ? trim($request->query('tab')) : 'locations';
        if (! in_array($activeTab, ['locations', 'hours', 'staff', 'fhir'], true)) {
            $activeTab = 'locations';
        }

        return view('master::admin.healthcare_services.show', [
            'service' => $healthcareService,
            'availableLocations' => $availableLocations,
            'organizations' => Organization::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'categories' => FhirHealthcareServiceCategory::cases(),
            'serviceTypes' => FhirHealthcareServiceType::cases(),
            'locationRoles' => HealthcareServiceLocationRole::cases(),
            'physicalTypes' => $nonBedPhysicalTypes,
            'activeTab' => $activeTab,
        ]);
    }

    public function store(StoreHealthcareServiceRequest $request): RedirectResponse
    {
        $service = $this->healthcareServiceService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.healthcare_services.index')
            ->with('status', sprintf('Layanan FHIR %s (%s) berhasil dibuat.', $service->name, $service->code));
    }

    public function update(StoreHealthcareServiceRequest $request, HealthcareService $healthcareService): RedirectResponse
    {
        $service = $this->healthcareServiceService->update(
            $healthcareService,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        $returnTo = $request->input('return_to');
        if (is_string($returnTo) && str_starts_with($returnTo, '/')) {
            return redirect($returnTo)
                ->with('status', sprintf('Layanan FHIR %s (%s) berhasil diperbarui.', $service->name, $service->code));
        }

        return redirect()
            ->route('admin.master.healthcare_services.index')
            ->with('status', sprintf('Layanan FHIR %s (%s) berhasil diperbarui.', $service->name, $service->code));
    }

    public function updateHours(
        UpdateHealthcareServiceHoursRequest $request,
        HealthcareService $healthcareService,
    ): RedirectResponse {
        $service = $this->healthcareServiceService->updateOperatingHours(
            $healthcareService,
            $request->availableTimesPayload(),
            $request->notAvailablePayload(),
            $request->availabilityExceptionsValue(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.healthcare_services.show', ['healthcareService' => $service, 'tab' => 'hours'])
            ->with('status', sprintf('Jam operasional & pengecualian layanan %s berhasil diperbarui.', $service->name));
    }

    public function toggle(Request $request, HealthcareService $healthcareService): RedirectResponse
    {
        $service = $this->healthcareServiceService->toggleActive(
            $healthcareService,
            actorUserId: $request->user()?->id,
        );

        $state = $service->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $returnTo = $request->input('return_to');
        if (is_string($returnTo) && str_starts_with($returnTo, '/')) {
            return redirect($returnTo)
                ->with('status', sprintf('Layanan FHIR %s (%s) berhasil %s.', $service->name, $service->code, $state));
        }

        return redirect()
            ->route('admin.master.healthcare_services.index')
            ->with('status', sprintf('Layanan FHIR %s (%s) berhasil %s.', $service->name, $service->code, $state));
    }

    public function fhirJson(HealthcareService $healthcareService): JsonResponse
    {
        return response()->json(
            $healthcareService->fhir_payload ?? [
                'resourceType' => 'HealthcareService',
                'active' => $healthcareService->is_active,
                'name' => $healthcareService->name,
            ],
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }
}
