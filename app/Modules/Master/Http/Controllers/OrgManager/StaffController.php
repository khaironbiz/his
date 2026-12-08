<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\OrgManager;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Http\Requests\StoreUnitPractitionerRoleRequest;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class StaffController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $userId = (string) $request->user()?->id;
        $managedIds = $this->organizationScope->managedOrganizationIds($userId, OrganizationScopeInterface::CAPABILITY_STAFF);

        $staffRoles = $managedIds === []
            ? collect()
            : PractitionerRole::query()
                ->whereIn('organization_id', $managedIds)
                ->with(['practitioner.profession', 'practitioner.user', 'organization', 'healthcareService'])
                ->orderByDesc('is_active')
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

        DB::transaction(function () use ($organizationId, $practitionerId, $healthcareServiceId, $userId): void {
            /** @var PractitionerRole $role */
            $role = PractitionerRole::query()->updateOrCreate(
                [
                    'organization_id' => $organizationId,
                    'practitioner_id' => $practitionerId,
                    'healthcare_service_id' => $healthcareServiceId,
                ],
                ['is_active' => true],
            );

            $this->auditLogger->log(
                eventType: 'master.unit_staff.assigned',
                actorUserId: $userId,
                metadata: [
                    'practitioner_role_id' => $role->id,
                    'organization_id' => $organizationId,
                    'practitioner_id' => $practitionerId,
                    'healthcare_service_id' => $healthcareServiceId,
                ],
            );
        });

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

        DB::transaction(function () use ($practitionerRole, $userId): void {
            $practitionerRole->forceFill(['is_active' => ! $practitionerRole->is_active])->save();

            $this->auditLogger->log(
                eventType: 'master.unit_staff.toggled',
                actorUserId: $userId,
                metadata: [
                    'practitioner_role_id' => $practitionerRole->id,
                    'organization_id' => $practitionerRole->organization_id,
                    'is_active' => $practitionerRole->is_active,
                ],
            );
        });

        return redirect()
            ->route('org_manager.staff.index')
            ->with('status', sprintf('Status penugasan staf kini %s.', $practitionerRole->is_active ? 'AKTIF' : 'NONAKTIF'));
    }
}
