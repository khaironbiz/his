<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Dokter;

use App\Http\Controllers\Controller;
use App\Modules\Clinical\Http\Requests\StoreSoapNoteRequest;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\Observation;
use App\Modules\Clinical\Services\ClinicalNoteService;
use App\Modules\Clinical\Services\FhirClinicalNotePayloadBuilder;
use App\Modules\Pharmacy\Domain\Enums\FhirMedicationRoute;
use App\Modules\Pharmacy\Domain\Enums\FhirOrderableDrugForm;
use App\Modules\Pharmacy\Services\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class EncounterWorkspaceController extends Controller
{
    public function __construct(
        private readonly ClinicalNoteService $clinicalNoteService,
        private readonly FhirClinicalNotePayloadBuilder $clinicalNoteFhirBuilder,
        private readonly PrescriptionService $prescriptionService,
    ) {}

    public function show(Encounter $encounter): View
    {
        $encounter->load([
            'patient.allergies',
            'observations' => static fn ($query) => $query->orderByDesc('effective_at')->orderByDesc('created_at'),
            'clinicalNotes.author.roles',
            'clinicalNotes.profession',
            'clinicalNotes.verifiedByDpjp',
        ]);

        // Ambil 1 hasil pemeriksaan terbaru per jenis tanda vital (berdasarkan LOINC code) agar tidak berulang
        $latestVitals = $encounter->observations
            ->unique(static fn (Observation $obs): string => $obs->loinc_code !== '' ? $obs->loinc_code : mb_strtolower($obs->display_name))
            ->values();

        return view('clinical::dokter.encounters.show', [
            'encounter' => $encounter,
            'latestVitals' => $latestVitals,
            'prescriptions' => $this->prescriptionService->listForEncounter($encounter->id),
            'medicationRoutes' => FhirMedicationRoute::cases(),
            'drugForms' => FhirOrderableDrugForm::cases(),
        ]);
    }

    public function storeSoap(StoreSoapNoteRequest $request, Encounter $encounter): RedirectResponse
    {
        $this->clinicalNoteService->createSoap($request->toDto($encounter));

        return redirect()
            ->route('dokter.clinical.encounters.show', $encounter)
            ->with('status', 'CPPT SOAP berhasil disimpan dan ditandatangani.');
    }

    public function verifyDpjp(Request $request, ClinicalNote $clinicalNote): RedirectResponse
    {
        $this->clinicalNoteService->verifyByDpjp($clinicalNote, (string) $request->user()->id);

        return redirect()
            ->route('dokter.clinical.encounters.show', $clinicalNote->encounter_id)
            ->with('status', 'CPPT berhasil diverifikasi oleh DPJP (status FHIR: final).');
    }

    public function noteFhirJson(ClinicalNote $clinicalNote): JsonResponse
    {
        return response()->json(
            $this->clinicalNoteFhirBuilder->build($clinicalNote),
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }
}
