<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Http\Requests\SavePractitionerRoleRequest;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Services\FhirPractitionerRolePayloadBuilder;
use App\Modules\Master\Services\PractitionerRoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PractitionerRoleController extends Controller
{
    public function __construct(
        private readonly PractitionerRoleService $practitionerRoleService,
        private readonly FhirPractitionerRolePayloadBuilder $fhirBuilder,
    ) {}

    public function store(SavePractitionerRoleRequest $request, Practitioner $practitioner): RedirectResponse
    {
        $this->practitionerRoleService->attach(
            practitioner: $practitioner,
            dto: $request->toDto(),
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', ['practitioner' => $practitioner, 'tab' => 'roles'])
            ->with('status', 'Penugasan unit & layanan praktisi berhasil ditambahkan.');
    }

    public function update(
        SavePractitionerRoleRequest $request,
        Practitioner $practitioner,
        PractitionerRole $practitionerRole,
    ): RedirectResponse {
        $this->practitionerRoleService->update(
            practitioner: $practitioner,
            role: $practitionerRole,
            dto: $request->toDto(),
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', ['practitioner' => $practitioner, 'tab' => 'roles'])
            ->with('status', 'Penugasan unit & layanan praktisi berhasil diperbarui.');
    }

    public function setPrimary(
        Request $request,
        Practitioner $practitioner,
        PractitionerRole $practitionerRole,
    ): RedirectResponse {
        $this->practitionerRoleService->setPrimary(
            practitioner: $practitioner,
            role: $practitionerRole,
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', ['practitioner' => $practitioner, 'tab' => 'roles'])
            ->with('status', 'Penugasan utama praktisi berhasil diperbarui.');
    }

    public function toggle(
        Request $request,
        Practitioner $practitioner,
        PractitionerRole $practitionerRole,
    ): RedirectResponse {
        $updated = $this->practitionerRoleService->toggleActive(
            practitioner: $practitioner,
            role: $practitionerRole,
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', ['practitioner' => $practitioner, 'tab' => 'roles'])
            ->with('status', sprintf(
                'Status penugasan kini %s.',
                $updated->is_active ? 'AKTIF' : 'NONAKTIF',
            ));
    }

    public function destroy(
        Request $request,
        Practitioner $practitioner,
        PractitionerRole $practitionerRole,
    ): RedirectResponse {
        $this->practitionerRoleService->detach(
            practitioner: $practitioner,
            role: $practitionerRole,
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', ['practitioner' => $practitioner, 'tab' => 'roles'])
            ->with('status', 'Penugasan praktisi berhasil dilepaskan.');
    }

    public function fhirJson(Practitioner $practitioner, PractitionerRole $practitionerRole): JsonResponse
    {
        abort_if($practitionerRole->practitioner_id !== $practitioner->id, 404);

        $payload = $practitionerRole->fhir_payload ?: $this->fhirBuilder->build($practitionerRole);

        return response()->json($payload, 200, [
            'Content-Type' => 'application/fhir+json; charset=utf-8',
        ]);
    }
}
