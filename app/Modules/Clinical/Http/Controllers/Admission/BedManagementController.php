<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Clinical\Http\Requests\AssignEncounterToBedRequest;
use App\Modules\Clinical\Services\BedManagementService;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Master\Domain\Enums\WardEncounterClass;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class BedManagementController extends Controller
{
    public function __construct(
        private readonly BedManagementService $bedManagementService,
        private readonly EncounterMasterLookupInterface $masterLookup,
    ) {}

    public function index(Request $request): View
    {
        $wardFilter = $request->string('ward_id')->trim()->toString();
        $encounterClassFilter = $request->string('encounter_class')->trim()->toString();
        $statusFilter = $request->string('status')->trim()->toString();
        $careClassFilter = $request->string('care_class')->trim()->toString();
        $search = $request->string('q')->trim()->toString();

        if ($wardFilter !== '' && ! Str::isUuid($wardFilter)) {
            $wardFilter = '';
        }

        $board = $this->bedManagementService->buildBoardData(
            wardId: $wardFilter !== '' ? $wardFilter : null,
            statusFilter: $statusFilter !== '' ? $statusFilter : null,
            careClassFilter: $careClassFilter !== '' ? $careClassFilter : null,
            search: $search !== '' ? $search : null,
            encounterClassFilter: $encounterClassFilter !== '' ? $encounterClassFilter : null,
        );

        return view('clinical::admission.beds.index', [
            'allWards' => $board['all_wards'],
            'wards' => $board['wards'],
            'stats' => $board['stats'],
            'candidateEncounters' => $board['candidate_encounters'],
            'practitioners' => $this->masterLookup->listActivePractitioners(),
            'careClasses' => InpatientCareClass::ordered(),
            'wardEncounterClasses' => WardEncounterClass::cases(),
            'wardFilter' => $wardFilter,
            'encounterClassFilter' => $encounterClassFilter,
            'statusFilter' => $statusFilter,
            'careClassFilter' => $careClassFilter,
            'search' => $search,
        ]);
    }

    public function assign(AssignEncounterToBedRequest $request, string $bed): RedirectResponse
    {
        if (! Str::isUuid($bed)) {
            abort(404);
        }

        $result = $this->bedManagementService->assignEncounterToBed($request->toDto($bed));
        $encounter = $result['encounter'];
        $patientName = $encounter->patient?->full_name ?? 'Pasien';
        $bedName = $encounter->location?->name ?? 'bed terpilih';

        $message = match ($result['mode']) {
            'escalated' => "{$patientName} berhasil dieskalasi ke Rawat Inap ({$encounter->encounter_number}) dan ditempatkan di {$bedName}.",
            'transferred' => "{$patientName} ({$encounter->encounter_number}) berhasil dipindahkan ke {$bedName}. Bed sebelumnya kini berstatus Pembersihan.",
            default => "{$patientName} ({$encounter->encounter_number}) berhasil ditempatkan di {$bedName}.",
        };

        $redirectParams = $request->filled('ward_id') ? ['ward_id' => (string) $request->input('ward_id')] : [];

        return redirect()
            ->route('admission.clinical.beds.index', $redirectParams)
            ->with('status', $message);
    }

    public function markReady(Request $request, string $bed): RedirectResponse
    {
        if (! Str::isUuid($bed)) {
            abort(404);
        }

        $location = $this->bedManagementService->markBedReady($bed, (string) $request->user()->id);

        $redirectParams = $request->filled('ward_id') ? ['ward_id' => (string) $request->input('ward_id')] : [];

        return redirect()
            ->route('admission.clinical.beds.index', $redirectParams)
            ->with('status', "Bed {$location->name} ({$location->code}) kini berstatus Tersedia (Unoccupied) dan siap ditempati.");
    }
}
