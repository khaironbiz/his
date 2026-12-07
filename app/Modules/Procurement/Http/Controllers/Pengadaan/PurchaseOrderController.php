<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\Pengadaan;

use App\Modules\Procurement\Domain\Enums\PharmacyOrderType;
use App\Modules\Procurement\Domain\Enums\PurchaseRequisitionStatus;
use App\Modules\Procurement\Http\Requests\StorePurchaseOrderRequest;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use App\Modules\Procurement\Services\PurchaseOrderService;
use App\Modules\Procurement\Services\VendorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Controller EKSKLUSIF role `pengadaan` untuk menerbitkan & mengelola Purchase Order (PO / Surat Pesanan).
 */
class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderService $service,
        private readonly VendorService $vendorService,
    ) {}

    public function index(Request $request): View
    {
        $vendors = Vendor::query()
            ->with(['vendorManufacturers.manufacturer'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $approvedPrs = PurchaseRequisition::query()
            ->with(['warehouse', 'items.item.manufacturer', 'items.preferredVendor'])
            ->whereIn('status', [
                PurchaseRequisitionStatus::APPROVED->value,
                PurchaseRequisitionStatus::PARTIALLY_ORDERED->value,
            ])
            ->latest()
            ->get();

        $selectedPr = null;
        $prId = $request->query('pr_id');
        if (is_string($prId) && $prId !== '') {
            $selectedPr = $approvedPrs->firstWhere('id', $prId);
        }

        $orders = PurchaseOrder::query()
            ->with(['vendor', 'warehouse', 'purchaseRequisition', 'items.item.manufacturer'])
            ->latest()
            ->limit(30)
            ->get();

        // Peta vendor_id => list of active manufacturer_id untuk filter & validasi interaktif di UI
        $vendorManufacturerMap = [];
        foreach ($vendors as $vendor) {
            $vendorManufacturerMap[(string) $vendor->id] = $this->vendorService->activeManufacturerIdsForVendor((string) $vendor->id);
        }

        return view('procurement::pengadaan.orders.index', [
            'vendors' => $vendors,
            'warehouses' => $warehouses,
            'approvedPrs' => $approvedPrs,
            'selectedPr' => $selectedPr,
            'orders' => $orders,
            'orderTypes' => PharmacyOrderType::cases(),
            'vendorManufacturerMap' => $vendorManufacturerMap,
            'itemSearchUrl' => route('pengadaan.procurement.orders.items.search'),
        ]);
    }

    public function searchItems(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $vendorId = is_string($request->query('vendor_id')) ? trim((string) $request->query('vendor_id')) : null;

        if (mb_strlen($q) < 3) {
            return response()->json([
                'data' => [],
                'meta' => ['min_length' => 3],
            ]);
        }

        return response()->json([
            'data' => $this->service->searchOrderableItems($q, $vendorId, 20),
            'meta' => ['min_length' => 3],
        ]);
    }

    public function store(StorePurchaseOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $po = $this->service->create(
            vendorId: (string) $validated['vendor_id'],
            items: $validated['items'],
            actorId: (string) $request->user()->id,
            meta: [
                'purchase_requisition_id' => $validated['purchase_requisition_id'] ?? null,
                'warehouse_id' => $validated['warehouse_id'] ?? null,
                'order_type' => $validated['order_type'] ?? PharmacyOrderType::REGULAR->value,
                'order_date' => $validated['order_date'] ?? null,
                'expected_delivery_date' => $validated['expected_delivery_date'] ?? null,
                'payment_term_days' => $validated['payment_term_days'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ],
        );

        return redirect()
            ->route('pengadaan.procurement.orders.index')
            ->with('status', "Order Pembelian / Surat Pesanan {$po->po_number} berhasil diterbitkan ke {$po->vendor?->name}.");
    }

    public function print(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['vendor', 'warehouse', 'purchaseRequisition', 'items.item.manufacturer']);

        return view('procurement::pengadaan.orders.print', [
            'order' => $purchaseOrder,
        ]);
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $po = $this->service->cancel($purchaseOrder);

        return back()->with('status', "Order Pembelian {$po->po_number} berhasil dibatalkan.");
    }
}
