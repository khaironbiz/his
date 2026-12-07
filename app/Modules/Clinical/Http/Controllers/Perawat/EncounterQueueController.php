<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Perawat;

use App\Http\Controllers\Controller;
use App\Modules\Clinical\Domain\Enums\EncounterCareStage;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Http\Requests\UpdateEncounterCareStageRequest;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Services\EncounterAdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class EncounterQueueController extends Controller
{
    public function __construct(
        private readonly EncounterAdmissionService $encounterService,
    ) {}

    public function index(Request $request): View
    {
        $classFilter = $request->string('class')->trim()->toString();
        $search = $request->string('q')->trim()->toString();

        $query = Encounter::query()
            ->with(['patient', 'dpjp', 'location.parent'])
            ->whereNotIn('status', [FhirEncounterStatus::FINISHED->value, FhirEncounterStatus::CANCELLED->value])
            ->orderByRaw("CASE care_stage
                WHEN 'waiting_triage' THEN 1
                WHEN 'waiting_nurse' THEN 2
                WHEN 'nurse_assessment' THEN 3
                WHEN 'triage' THEN 4
                ELSE 5 END")
            ->orderBy('admitted_at');

        if ($classFilter !== '') {
            $query->where('class', $classFilter);
        }

        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->where('encounter_number', 'like', "%{$search}%")
                    ->orWhere('queue_number', 'like', "%{$search}%")
                    ->orWhereHas('patient', static function ($pq) use ($search): void {
                        $pq->where('mrn', 'like', "%{$search}%")
                            ->orWhere('full_name', 'like', "%{$search}%");
                    });
            });
        }

        return view('clinical::perawat.encounters.index', [
            'encounters' => $query->limit(60)->get(),
            'classes' => FhirEncounterClass::cases(),
            'classFilter' => $classFilter,
            'search' => $search,
        ]);
    }

    public function updateStage(UpdateEncounterCareStageRequest $request, Encounter $encounter): RedirectResponse
    {
        $targetStage = EncounterCareStage::from((string) $request->validated('care_stage'));
        $updated = $this->encounterService->transitionCareStage(
            $encounter,
            $targetStage,
            (string) $request->user()->id,
        );

        if (in_array($targetStage, [EncounterCareStage::NURSE_ASSESSMENT, EncounterCareStage::TRIAGE], true)) {
            return redirect()
                ->route('perawat.clinical.observations.index', $updated)
                ->with('status', "Tahap {$updated->care_stage->label()} dimulai. Silakan catat observasi tanda vital.");
        }

        return redirect()
            ->route('perawat.clinical.encounters.index')
            ->with('status', "Kunjungan {$updated->encounter_number} diarahkan ke tahap {$updated->care_stage->label()}.");
    }
}
