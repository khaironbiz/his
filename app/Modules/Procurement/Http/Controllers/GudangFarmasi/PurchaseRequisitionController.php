<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangFarmasi;

use App\Modules\Procurement\Http\Requests\StorePurchaseRequisitionRequest;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Services\PharmacyWarehouseService;
use App\Modules\Procurement\Services\PurchaseRequisitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class PurchaseRequisitionController extends Controller
{
    public function __construct(
        private readonly PurchaseRequisitionService $service,
        private readonly PharmacyWarehouseService $warehouseService,
    ) {}

    public function index(): View
    {
        $warehouse = $this->warehouseService->ensureDefaultPharmacyWarehouse();

        $requisitions = PurchaseRequisition::query()
            ->with(['warehouse', 'items.item.manufacturer', 'items.preferredVendor', 'purchaseOrders'])
            ->latest()
            ->limit(30)
            ->get();

        $items = InventoryItem::query()
            ->where('warehouse_scope', 'pharmacy')
            ->where('is_active', true)
            ->with('manufacturer')
            ->orderBy('name')
            ->get();

        $vendors = Vendor::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $lowStockSuggestions = $this->service->lowStockSuggestions((string) $warehouse->id);

        return view('procurement::gudang_farmasi.requisitions.index', [
            'warehouse' => $warehouse,
            'requisitions' => $requisitions,
            'items' => $items,
            'vendors' => $vendors,
            'lowStockSuggestions' => $lowStockSuggestions,
        ]);
    }

    public function store(StorePurchaseRequisitionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $warehouseId = ! empty($validated['warehouse_id'])
            ? (string) $validated['warehouse_id']
            : (string) $this->warehouseService->ensureDefaultPharmacyWarehouse()->id;

        $pr = $this->service->create(
            warehouseId: $warehouseId,
            requestedBy: (string) $request->user()->id,
            items: $validated['items'],
            meta: [
                'priority' => $validated['priority'] ?? 'normal',
                'needed_by_date' => $validated['needed_by_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'supply_scope' => 'pharmacy',
            ],
        );

        return redirect()
            ->route('gudang_farmasi.procurement.requisitions.index')
            ->with('status', "Usulan Pembelian {$pr->pr_number} berhasil diajukan ke Unit Pengadaan.");
    }
}
