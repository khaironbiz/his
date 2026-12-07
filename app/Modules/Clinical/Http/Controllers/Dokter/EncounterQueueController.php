<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Dokter;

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
                WHEN 'waiting_doctor' THEN 1
                WHEN 'triage' THEN 2
                WHEN 'doctor_exam' THEN 3
                WHEN 'inpatient_care' THEN 4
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

        return view('clinical::dokter.encounters.index', [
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
            $request->validated('discharge_disposition'),
        );

        if ($targetStage === EncounterCareStage::DOCTOR_EXAM) {
            return redirect()
                ->route('dokter.clinical.encounters.show', $updated)
                ->with('status', "Pemeriksaan dokter dimulai untuk {$updated->patient->full_name}.");
        }

        return redirect()
            ->route('dokter.clinical.encounters.index')
            ->with('status', "Tahap kunjungan {$updated->encounter_number} diperbarui menjadi {$updated->care_stage->label()}.");
    }
}
