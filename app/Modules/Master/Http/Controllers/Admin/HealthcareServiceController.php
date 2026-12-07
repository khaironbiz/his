<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceType;
use App\Modules\Master\Http\Requests\StoreHealthcareServiceRequest;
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
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $services = HealthcareService::query()
            ->with(['organization', 'locations'])
            ->withCount('practitionerRoles')
            ->when(
                $selectedCategory !== '' && FhirHealthcareServiceCategory::tryFrom($selectedCategory) !== null,
                static fn ($query) => $query->where('category', $selectedCategory),
            )
            ->when(
                $search !== '',
                static function ($query) use ($search): void {
                    $like = '%'.strtolower($search).'%';
                    $query->where(static function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(code) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(specialty_display, \'\')) LIKE ?', [$like]);
                    });
                },
            )
            ->orderBy('category')
            ->orderBy('code')
            ->get();

        $allCounts = HealthcareService::query()->get(['is_active', 'appointment_required']);

        return view('master::admin.healthcare_services.index', [
            'services' => $services,
            'organizations' => Organization::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'locations' => Location::query()->where('fhir_status', 'active')->orderBy('code')->get(['id', 'code', 'name', 'physical_type']),
            'categories' => FhirHealthcareServiceCategory::cases(),
            'serviceTypes' => FhirHealthcareServiceType::cases(),
            'selectedCategory' => $selectedCategory,
            'search' => $search,
            'stats' => [
                'total' => $allCounts->count(),
                'active' => $allCounts->where('is_active', true)->count(),
                'appointment_required' => $allCounts->where('appointment_required', true)->count(),
            ],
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

        return redirect()
            ->route('admin.master.healthcare_services.index')
            ->with('status', sprintf('Layanan FHIR %s (%s) berhasil diperbarui.', $service->name, $service->code));
    }

    public function toggle(Request $request, HealthcareService $healthcareService): RedirectResponse
    {
        $service = $this->healthcareServiceService->toggleActive(
            $healthcareService,
            actorUserId: $request->user()?->id,
        );

        $state = $service->is_active ? 'diaktifkan' : 'dinonaktifkan';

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
