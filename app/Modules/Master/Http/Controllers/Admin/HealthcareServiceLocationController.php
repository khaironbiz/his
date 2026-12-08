<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Http\Requests\SaveHealthcareServiceLocationRequest;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\HealthcareServiceLocation;
use App\Modules\Master\Services\HealthcareServiceLocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class HealthcareServiceLocationController extends Controller
{
    public function __construct(
        private readonly HealthcareServiceLocationService $locationService,
    ) {}

    public function store(
        SaveHealthcareServiceLocationRequest $request,
        HealthcareService $healthcareService,
    ): RedirectResponse {
        $mapping = $this->locationService->attach(
            $healthcareService,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.healthcare_services.show', ['healthcareService' => $healthcareService, 'tab' => 'locations'])
            ->with('status', sprintf('Lokasi %s berhasil dipetakan ke layanan %s.', $mapping->location?->name ?? '-', $healthcareService->name));
    }

    public function update(
        SaveHealthcareServiceLocationRequest $request,
        HealthcareService $healthcareService,
        HealthcareServiceLocation $serviceLocation,
    ): RedirectResponse {
        $mapping = $this->locationService->update(
            $healthcareService,
            $serviceLocation,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.healthcare_services.show', ['healthcareService' => $healthcareService, 'tab' => 'locations'])
            ->with('status', sprintf('Pemetaan lokasi %s berhasil diperbarui.', $mapping->location?->name ?? '-'));
    }

    public function setPrimary(
        Request $request,
        HealthcareService $healthcareService,
        HealthcareServiceLocation $serviceLocation,
    ): RedirectResponse {
        $mapping = $this->locationService->setPrimary(
            $healthcareService,
            $serviceLocation,
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.healthcare_services.show', ['healthcareService' => $healthcareService, 'tab' => 'locations'])
            ->with('status', sprintf('Lokasi %s ditetapkan sebagai Lokasi Utama layanan %s.', $mapping->location?->name ?? '-', $healthcareService->name));
    }

    public function toggle(
        Request $request,
        HealthcareService $healthcareService,
        HealthcareServiceLocation $serviceLocation,
    ): RedirectResponse {
        $mapping = $this->locationService->toggleActive(
            $healthcareService,
            $serviceLocation,
            actorUserId: $request->user()?->id,
        );

        $state = $mapping->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.healthcare_services.show', ['healthcareService' => $healthcareService, 'tab' => 'locations'])
            ->with('status', sprintf('Pemetaan lokasi %s berhasil %s.', $mapping->location?->name ?? '-', $state));
    }

    public function destroy(
        Request $request,
        HealthcareService $healthcareService,
        HealthcareServiceLocation $serviceLocation,
    ): RedirectResponse {
        $locationName = $serviceLocation->location?->name ?? 'Lokasi';

        $this->locationService->detach(
            $healthcareService,
            $serviceLocation,
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.healthcare_services.show', ['healthcareService' => $healthcareService, 'tab' => 'locations'])
            ->with('status', sprintf('Pemetaan %s berhasil dilepas dari layanan %s.', $locationName, $healthcareService->name));
    }
}
