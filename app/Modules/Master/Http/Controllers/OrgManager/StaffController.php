<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\OrgManager;

use App\Http\Controllers\Controller;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Domain\DTOs\SavePractitionerRoleDto;
use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Modules\Master\Http\Requests\StoreUnitPractitionerRoleRequest;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Services\PractitionerRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class StaffController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
        private readonly PractitionerRoleService $practitionerRoleService,
    ) {}

    public function index(Request $request): View
    {
        $userId = (string) $request->user()?->id;
        $managedIds = $this->organizationScope->managedOrganizationIds($userId, OrganizationScopeInterface::CAPABILITY_STAFF);

        $staffRoles = $managedIds === []
            ? collect()
            : PractitionerRole::query()
                ->whereIn('organization_id', $managedIds)
                ->with(['practitioner.profession', 'practitioner.user', 'organization', 'healthcareService', 'location'])
                ->orderByDesc('is_active')
                ->orderByDesc('is_primary')
                ->orderBy('created_at')
                ->get();

        $organizations = $managedIds === []
            ? collect()
            : Organization::query()
                ->whereIn('id', $managedIds)
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name']);

        $services = $managedIds === []
            ? collect()
            : HealthcareService::query()
                ->whereIn('organization_id', $managedIds)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'organization_id', 'code', 'name']);

        return view('master::org_manager.staff.index', [
            'staffRoles' => $staffRoles,
            'organizations' => $organizations,
            'services' => $services,
            'roleCodes' => FhirPractitionerRoleCode::cases(),
            'practitioners' => Practitioner::query()
                ->where('is_active', true)
                ->with('profession')
                ->orderBy('full_name')
                ->get(),
        ]);
    }

    public function store(StoreUnitPractitionerRoleRequest $request): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $organizationId = (string) $request->string('organization_id');
        $practitionerId = (string) $request->string('practitioner_id');
        $healthcareServiceId = $request->filled('healthcare_service_id')
            ? $request->string('healthcare_service_id')->toString()
            : null;
        $roleCode = FhirPractitionerRoleCode::tryFrom((string) $request->input('role_code', 'doctor'))
            ?? FhirPractitionerRoleCode::DOCTOR;

        abort_unless(
            $this->organizationScope->canManageOrganization($userId, $organizationId, OrganizationScopeInterface::CAPABILITY_STAFF),
            403,
            'Organisasi ini berada di luar cakupan pengelolaan staf Anda.'
        );

        if ($healthcareServiceId !== null) {
            $serviceOrgId = HealthcareService::query()->whereKey($healthcareServiceId)->value('organization_id');
            abort_if(
                $serviceOrgId === null
                || ! $this->organizationScope->canManageOrganization($userId, (string) $serviceOrgId, OrganizationScopeInterface::CAPABILITY_STAFF),
                403,
                'Layanan kesehatan yang dipilih berada di luar cakupan pengelolaan Anda.'
            );
        }

        /** @var Practitioner $practitioner */
        $practitioner = Practitioner::query()->findOrFail($practitionerId);

        $dto = new SavePractitionerRoleDto(
            organizationId: $organizationId,
            healthcareServiceId: $healthcareServiceId,
            roleCode: $roleCode,
            locationId: $request->filled('location_id') ? $request->string('location_id')->toString() : null,
            isPrimary: $request->boolean('is_primary'),
            effectiveFrom: $request->filled('effective_from') ? $request->string('effective_from')->toString() : null,
            effectiveTo: $request->filled('effective_to') ? $request->string('effective_to')->toString() : null,
            isActive: true,
        );

        $existing = PractitionerRole::query()
            ->where('practitioner_id', $practitioner->id)
            ->where('organization_id', $organizationId)
            ->where('role_code', $roleCode->value)
            ->when(
                $healthcareServiceId === null,
                fn ($q) => $q->whereNull('healthcare_service_id'),
                fn ($q) => $q->where('healthcare_service_id', $healthcareServiceId),
            )
            ->first();

        if ($existing !== null) {
            $this->practitionerRoleService->update($practitioner, $existing, $dto, actorUserId: $userId);
        } else {
            $this->practitionerRoleService->attach($practitioner, $dto, actorUserId: $userId);
        }

        return redirect()
            ->route('org_manager.staff.index')
            ->with('status', 'Penugasan staf / praktisi pada unit berhasil disimpan.');
    }

    public function toggle(Request $request, PractitionerRole $practitionerRole): RedirectResponse
    {
        $userId = (string) $request->user()?->id;

        abort_if(
            $practitionerRole->organization_id === null
            || ! $this->organizationScope->canManageOrganization($userId, $practitionerRole->organization_id, OrganizationScopeInterface::CAPABILITY_STAFF),
            403,
            'Penugasan staf ini berada di luar cakupan pengelolaan Anda.'
        );

        /** @var Practitioner $practitioner */
        $practitioner = $practitionerRole->practitioner()->firstOrFail();

        $updated = $this->practitionerRoleService->toggleActive(
            practitioner: $practitioner,
            role: $practitionerRole,
            actorUserId: $userId,
        );

        return redirect()
            ->route('org_manager.staff.index')
            ->with('status', sprintf('Status penugasan staf kini %s.', $updated->is_active ? 'AKTIF' : 'NONAKTIF'));
    }
}
