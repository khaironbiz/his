<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Http\Controllers\Apoteker;

use App\Http\Controllers\Controller;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\MedicationRequestItem;
use App\Modules\Pharmacy\Services\PharmacyWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DispenseQueueController extends Controller
{
    public function __construct(
        private readonly PharmacyWorkflowService $workflowService,
    ) {}

    public function index(): View
    {
        return view('pharmacy::apoteker.queue.index', [
            'prescriptions' => MedicationRequest::query()
                ->with(['items.medication', 'items.ingredients.medication', 'items.reviews', 'items.clarifications'])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function review(Request $request, MedicationRequestItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'admin_ok' => ['boolean'],
            'pharmaceutical_ok' => ['boolean'],
            'clinical_ok' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $this->workflowService->reviewItem(
            item: $item,
            reviewerId: (string) $request->user()->id,
            adminOk: (bool) ($validated['admin_ok'] ?? false),
            pharmaceuticalOk: (bool) ($validated['pharmaceutical_ok'] ?? false),
            clinicalOk: (bool) ($validated['clinical_ok'] ?? false),
            notes: $validated['notes'] ?? null,
        );

        return redirect()->route('apoteker.pharmacy.queue.index')->with('status', 'Telaah resep berhasil dicatat.');
    }

    public function clarify(Request $request, MedicationRequestItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'proposed_change' => ['required', 'string', 'max:500'],
        ]);

        $this->workflowService->requestClarification(
            item: $item,
            pharmacistId: (string) $request->user()->id,
            proposedChange: $validated['proposed_change'],
        );

        return redirect()->route('apoteker.pharmacy.queue.index')->with('status', 'Permintaan klarifikasi/substitusi dikirim ke Dokter.');
    }

    public function dispense(Request $request, MedicationRequest $medicationRequest): RedirectResponse
    {
        $validated = $request->validate([
            'double_check_by' => ['nullable', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
        ]);

        $this->workflowService->dispense(
            request: $medicationRequest,
            dispensedById: (string) $request->user()->id,
            doubleCheckById: $validated['double_check_by'] ?? null,
            warehouseId: $validated['warehouse_id'] ?? null,
        );

        return redirect()->route('apoteker.pharmacy.queue.index')->with('status', 'Obat berhasil diserahkan (dispensed).');
    }
}
