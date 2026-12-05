<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Perawat;

use App\Http\Controllers\Controller;
use App\Modules\Clinical\Http\Requests\StoreObservationRequest;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Services\ObservationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class ObservationController extends Controller
{
    public function __construct(
        private readonly ObservationService $observationService,
    ) {}

    public function index(Encounter $encounter): View
    {
        $encounter->load(['patient.allergies', 'observations']);

        return view('clinical::perawat.observations.index', [
            'encounter' => $encounter,
            'vitalsCatalog' => ObservationService::standardVitals(),
        ]);
    }

    public function store(StoreObservationRequest $request, Encounter $encounter): RedirectResponse
    {
        $this->observationService->record($request->toDto($encounter));

        return redirect()
            ->route('perawat.clinical.observations.index', $encounter)
            ->with('status', 'Catatan observasi klinis berhasil disimpan.');
    }
}
