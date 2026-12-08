<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Http\Requests\StoreOrganizationManagerRequest;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\OrganizationManager;
use App\Modules\Master\Services\OrganizationManagerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class OrganizationManagerController extends Controller
{
    public function __construct(
        private readonly OrganizationManagerService $managerService,
    ) {}

    public function searchUsers(Request $request, Organization $organization): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json([
                'data' => [],
                'meta' => ['min_length' => 3],
            ]);
        }

        return response()->json([
            'data' => $this->managerService->searchAssignableUsers($q, 20),
            'meta' => ['min_length' => 3],
        ]);
    }

    public function store(StoreOrganizationManagerRequest $request, Organization $organization): RedirectResponse
    {
        $manager = $this->managerService->assign(
            $organization,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.organizations.show', $organization)
            ->with('status', sprintf(
                '%s berhasil ditunjuk sebagai %s pada organisasi %s.',
                $manager->user?->name ?? 'Staf',
                $manager->displayTitle(),
                $organization->name,
            ));
    }

    public function update(
        StoreOrganizationManagerRequest $request,
        Organization $organization,
        OrganizationManager $manager,
    ): RedirectResponse {
        abort_if($manager->organization_id !== $organization->id, 404);

        $updated = $this->managerService->update(
            $manager,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.organizations.show', $organization)
            ->with('status', sprintf(
                'Penugasan manager %s (%s) berhasil diperbarui.',
                $updated->user?->name ?? 'Staf',
                $updated->displayTitle(),
            ));
    }

    public function toggle(
        Request $request,
        Organization $organization,
        OrganizationManager $manager,
    ): RedirectResponse {
        abort_if($manager->organization_id !== $organization->id, 404);

        $updated = $this->managerService->toggleActive(
            $manager,
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.organizations.show', $organization)
            ->with('status', sprintf(
                'Penugasan manager %s kini %s.',
                $updated->user?->name ?? 'Staf',
                $updated->is_active ? 'AKTIF' : 'NONAKTIF',
            ));
    }

    public function destroy(
        Request $request,
        Organization $organization,
        OrganizationManager $manager,
    ): RedirectResponse {
        abort_if($manager->organization_id !== $organization->id, 404);

        $userName = $manager->user?->name ?? 'Staf';
        $this->managerService->revoke($manager, actorUserId: $request->user()?->id);

        return redirect()
            ->route('admin.master.organizations.show', $organization)
            ->with('status', sprintf('Penugasan manager %s pada %s berhasil dicabut.', $userName, $organization->name));
    }
}
