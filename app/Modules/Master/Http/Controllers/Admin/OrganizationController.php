<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Domain\Enums\OrganizationManagerRole;
use App\Modules\Master\Http\Requests\StoreOrganizationRequest;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class OrganizationController extends Controller
{
    public function __construct(
        private readonly OrganizationService $organizationService,
    ) {}

    public function index(): View
    {
        $organizations = Organization::query()
            ->with(['parent', 'activeManagers.user'])
            ->withCount(['children', 'activeManagers'])
            ->orderBy('code')
            ->get();

        return view('master::admin.organizations.index', [
            'organizations' => $organizations,
            'types' => FhirOrganizationType::cases(),
        ]);
    }

    public function show(Organization $organization): View
    {
        $organization->load([
            'parent',
            'managers' => static fn ($query) => $query
                ->with(['user', 'assignedBy'])
                ->orderByDesc('is_active')
                ->orderByDesc('is_primary')
                ->orderBy('created_at'),
            'children' => static fn ($query) => $query
                ->withCount(['children', 'activeManagers'])
                ->with(['children' => static fn ($sub) => $sub->withCount('children')->orderBy('code')])
                ->orderBy('code'),
        ]);

        // Build breadcrumb ancestry (root -> ... -> parent)
        $ancestors = collect();
        $cursor = $organization->parent;
        $visited = [$organization->id];
        while ($cursor !== null && ! in_array($cursor->id, $visited, true)) {
            $visited[] = $cursor->id;
            $ancestors->prepend($cursor);
            $cursor = $cursor->parent()->first();
        }

        $oldUserId = old('user_id');
        $selectedManagerUserLabel = '';
        if (is_string($oldUserId) && $oldUserId !== '') {
            $selectedUser = User::query()->find($oldUserId, ['id', 'name', 'username']);
            if ($selectedUser !== null) {
                $selectedManagerUserLabel = sprintf('%s (%s)', $selectedUser->name, $selectedUser->username);
            }
        }

        return view('master::admin.organizations.show', [
            'organization' => $organization,
            'ancestors' => $ancestors,
            'allOrganizations' => Organization::query()->orderBy('code')->get(['id', 'code', 'name']),
            'types' => FhirOrganizationType::cases(),
            'managerRoles' => OrganizationManagerRole::cases(),
            'selectedManagerUserLabel' => $selectedManagerUserLabel,
        ]);
    }

    public function store(StoreOrganizationRequest $request): RedirectResponse
    {
        $org = $this->organizationService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return $this->redirectAfterSave(
            $request->input('return_to'),
            sprintf('Organisasi FHIR %s (%s) berhasil dibuat.', $org->name, $org->code),
        );
    }

    public function update(StoreOrganizationRequest $request, Organization $organization): RedirectResponse
    {
        $org = $this->organizationService->update(
            $organization,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return $this->redirectAfterSave(
            $request->input('return_to'),
            sprintf('Organisasi FHIR %s (%s) berhasil diperbarui.', $org->name, $org->code),
        );
    }

    private function redirectAfterSave(mixed $returnTo, string $message): RedirectResponse
    {
        if (is_string($returnTo) && str_starts_with($returnTo, '/admin/master/organizations')) {
            return redirect()->to($returnTo)->with('status', $message);
        }

        return redirect()
            ->route('admin.master.organizations.index')
            ->with('status', $message);
    }

    public function fhirJson(Organization $organization): JsonResponse
    {
        return response()->json(
            $organization->fhir_payload ?? ['resourceType' => 'Organization', 'name' => $organization->name],
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }
}
