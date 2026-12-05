<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Http\Controllers\Dokter;

use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\MedicationRequestItem;
use App\Modules\Pharmacy\Models\PrescriptionClarification;
use App\Modules\Pharmacy\Services\FhirMedicationRequestPayloadBuilder;
use App\Modules\Pharmacy\Services\PharmacyWorkflowService;
use App\Modules\Pharmacy\Services\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PrescriptionController extends Controller
{
    public function __construct(
        private readonly PrescriptionService $prescriptionService,
        private readonly PharmacyWorkflowService $workflowService,
        private readonly FhirMedicationRequestPayloadBuilder $fhirBuilder,
    ) {}

    public function searchMedications(Request $request): JsonResponse
    {
        $keyword = (string) $request->query('q', '');
        $medications = $this->prescriptionService->searchMedications($keyword);

        return response()->json([
            'data' => $medications,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'encounter_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'priority' => ['nullable', 'in:routine,urgent,stat'],
            'override_allergy' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medication_id' => ['nullable', 'uuid'],
            'items.*.is_compound' => ['nullable', 'boolean'],
            'items.*.compound_name' => ['nullable', 'string', 'max:180'],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.dosage_form' => ['nullable', 'string', 'max:24'],
            'items.*.dose' => ['nullable', 'string', 'max:64'],
            'items.*.route' => ['nullable', 'string', 'max:48'],
            'items.*.frequency' => ['nullable', 'string', 'max:64'],
            'items.*.duration' => ['nullable', 'string', 'max:48'],
            'items.*.instructions' => ['nullable', 'string', 'max:500'],
            'items.*.ingredients' => ['nullable', 'array'],
            'items.*.ingredients.*.medication_id' => ['required_with:items.*.ingredients', 'uuid'],
            'items.*.ingredients.*.qty' => ['required_with:items.*.ingredients', 'numeric', 'gt:0'],
        ]);

        $this->prescriptionService->createPrescription(
            encounterId: $validated['encounter_id'],
            patientId: $validated['patient_id'],
            prescriberId: (string) $request->user()->id,
            items: $validated['items'],
            priority: $validated['priority'] ?? 'routine',
            overrideAllergy: (bool) ($validated['override_allergy'] ?? false),
        );

        return back()->with('status', 'Resep elektronik berhasil dikirim ke Farmasi.');
    }

    public function fhirJson(MedicationRequest $medicationRequest): JsonResponse
    {
        return response()->json(
            $this->fhirBuilder->buildBundle($medicationRequest),
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }

    public function stopItem(Request $request, MedicationRequestItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'pin' => ['required', 'string', 'min:6'],
            'stop_reason' => ['required', 'string', 'max:500'],
        ]);

        $this->prescriptionService->stopItem(
            item: $item,
            actor: $request->user(),
            pin: $validated['pin'],
            reason: $validated['stop_reason'],
        );

        return back()->with('status', 'Obat telah dihentikan secara permanen.');
    }

    public function respondClarification(Request $request, PrescriptionClarification $clarification): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'doctor_response' => ['nullable', 'string', 'max:500'],
        ]);

        $this->workflowService->respondClarification(
            clarification: $clarification,
            doctorId: (string) $request->user()->id,
            status: $validated['status'],
            response: $validated['doctor_response'] ?? null,
        );

        return back()->with('status', 'Respons klarifikasi resep telah dicatat.');
    }
}
