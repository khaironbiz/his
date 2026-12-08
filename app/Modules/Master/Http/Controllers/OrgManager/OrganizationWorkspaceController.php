<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\OrgManager;

use App\Http\Controllers\Controller;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Http\Requests\StoreOrganizationRequest;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Services\OrganizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class OrganizationWorkspaceController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
        private readonly OrganizationService $organizationService,
    ) {}

    public function index(Request $request): View
    {
        $userId = (string) $request->user()?->id;
        $assignments = $this->organizationScope->directAssignmentsForUser($userId);
        $managedIds = $this->organizationScope->managedOrganizationIds($userId);
        $subOrgManagedIds = $this->organizationScope->managedOrganizationIds($userId, OrganizationScopeInterface::CAPABILITY_SUB_ORGS);

        $organizations = $managedIds === []
            ? collect()
            : Organization::query()
                ->whereIn('id', $managedIds)
                ->with(['parent', 'activeManagers.user'])
                ->withCount(['children', 'locations', 'practitionerRoles'])
                ->orderBy('code')
                ->get();

        return view('master::org_manager.organizations.index', [
            'assignments' => $assignments,
            'organizations' => $organizations,
            'subOrgManagedIds' => $subOrgManagedIds,
            'types' => FhirOrganizationType::cases(),
        ]);
    }

    public function show(Request $request, Organization $organization): View
    {
        $userId = (string) $request->user()?->id;

        abort_unless(
            $this->organizationScope->canManageOrganization($userId, $organization->id),
            403,
            'Organisasi ini berada di luar cakupan pengelolaan Anda.'
        );

        $canManageSubOrgs = $this->organizationScope->canManageOrganization(
            $userId,
            $organization->id,
            OrganizationScopeInterface::CAPABILITY_SUB_ORGS,
        );

        $organization->load([
            'parent',
            'activeManagers.user',
            'children' => static fn ($q) => $q->withCount(['children', 'locations'])->orderBy('code'),
            'locations' => static fn ($q) => $q->orderBy('code')->limit(20),
            'healthcareServices' => static fn ($q) => $q->orderBy('code'),
        ]);

        return view('master::org_manager.organizations.show', [
            'organization' => $organization,
            'canManageSubOrgs' => $canManageSubOrgs,
            'types' => FhirOrganizationType::cases(),
        ]);
    }

    public function store(StoreOrganizationRequest $request): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $dto = $request->toDto();

        abort_if(
            $dto->parentId === null
            || ! $this->organizationScope->canManageOrganization($userId, $dto->parentId, OrganizationScopeInterface::CAPABILITY_SUB_ORGS),
            403,
            'Anda hanya dapat membuat sub-organisasi di bawah organisasi yang menjadi cakupan kelola Anda.'
        );

        $org = $this->organizationService->create($dto, actorUserId: $userId);

        return redirect()
            ->route('org_manager.organizations.show', $org)
            ->with('status', sprintf('Sub-organisasi %s (%s) berhasil dibuat.', $org->name, $org->code));
    }

    public function update(StoreOrganizationRequest $request, Organization $organization): RedirectResponse
    {
        $userId = (string) $request->user()?->id;

        abort_unless(
            $this->organizationScope->canManageOrganization($userId, $organization->id, OrganizationScopeInterface::CAPABILITY_SUB_ORGS),
            403,
            'Anda tidak memiliki hak kelola sub-organisasi untuk mengubah unit ini.'
        );

        $dto = $request->toDto();

        if ($dto->parentId !== null && $dto->parentId !== $organization->parent_id) {
            abort_unless(
                $this->organizationScope->canManageOrganization($userId, $dto->parentId, OrganizationScopeInterface::CAPABILITY_SUB_ORGS),
                403,
                'Induk organisasi tujuan berada di luar cakupan kelola Anda.'
            );
        }

        $org = $this->organizationService->update($organization, $dto, actorUserId: $userId);

        return redirect()
            ->route('org_manager.organizations.show', $org)
            ->with('status', sprintf('Organisasi %s (%s) berhasil diperbarui.', $org->name, $org->code));
    }
}
