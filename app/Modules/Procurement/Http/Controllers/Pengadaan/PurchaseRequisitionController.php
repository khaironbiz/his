<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\Pengadaan;

use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Services\PurchaseRequisitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class PurchaseRequisitionController extends Controller
{
    public function __construct(
        private readonly PurchaseRequisitionService $service,
    ) {}

    public function index(): View
    {
        $requisitions = PurchaseRequisition::query()
            ->with(['warehouse', 'items.item.manufacturer', 'items.preferredVendor', 'purchaseOrders.vendor'])
            ->latest()
            ->limit(40)
            ->get();

        return view('procurement::pengadaan.requisitions.index', [
            'requisitions' => $requisitions,
        ]);
    }

    public function approve(Request $request, PurchaseRequisition $purchaseRequisition): RedirectResponse
    {
        $pr = $this->service->approve($purchaseRequisition, (string) $request->user()->id);

        return back()->with('status', "Usulan Pembelian {$pr->pr_number} disetujui dan siap dikonversi menjadi PO/SP.");
    }

    public function reject(Request $request, PurchaseRequisition $purchaseRequisition): RedirectResponse
    {
        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:500'],
        ]);

        $pr = $this->service->reject($purchaseRequisition, (string) $request->user()->id, $validated['rejected_reason']);

        return back()->with('status', "Usulan Pembelian {$pr->pr_number} ditolak.");
    }
}
