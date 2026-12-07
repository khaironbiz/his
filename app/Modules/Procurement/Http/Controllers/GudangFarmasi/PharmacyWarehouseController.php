<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangFarmasi;

use App\Modules\Pharmacy\Contracts\MedicationCatalogReaderInterface;
use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Pharmacy\Domain\Enums\FhirMedicationRoute;
use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Http\Requests\StoreGoodsReceiptRequest;
use App\Modules\Procurement\Http\Requests\StorePharmacySupplyItemRequest;
use App\Modules\Procurement\Http\Requests\StoreStockOpnameRequest;
use App\Modules\Procurement\Http\Requests\StoreVendorRequest;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\StockMovement;
use App\Modules\Procurement\Models\StockOpname;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use App\Modules\Procurement\Services\PharmacyWarehouseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class PharmacyWarehouseController extends Controller
{
    public function __construct(
        private readonly PharmacyWarehouseService $service,
        private readonly MedicationCatalogReaderInterface $medicationCatalog,
    ) {}

    public function stockIndex(Request $request): View
    {
        $warehouse = $this->service->ensureDefaultPharmacyWarehouse();
        $supplyTypeFilter = $request->query('supply_type');

        $itemsQuery = InventoryItem::query()
            ->where('warehouse_scope', 'pharmacy')
            ->with([
                'manufacturer',
                'barcodes',
                'batches' => static fn ($q) => $q->where('warehouse_id', $warehouse->id),
            ])
            ->orderBy('supply_type')
            ->orderBy('name');

        if (is_string($supplyTypeFilter) && in_array($supplyTypeFilter, PharmacySupplyType::values(), true)) {
            $itemsQuery->where('supply_type', $supplyTypeFilter);
        }

        $items = $itemsQuery->get();
        $kfaCatalog = $this->medicationCatalog->getByInventoryItemIds(
            $items->pluck('id')->map(static fn ($id): string => (string) $id)->all()
        );
        $vendors = Vendor::query()->where('is_active', true)->orderBy('name')->get();
        $recentMovements = StockMovement::query()
            ->with(['item', 'batch'])
            ->where('warehouse_id', $warehouse->id)
            ->orderByDesc('created_at')
            ->limit(15)
            ->get();

        return view('procurement::gudang_farmasi.stock.index', [
            'warehouse' => $warehouse,
            'items' => $items,
            'kfaCatalog' => $kfaCatalog,
            'bzaSearchUrl' => route('master.kfa_substances.search'),
            'manufacturerSearchUrl' => route('gudang_farmasi.procurement.manufacturers.search'),
            'vendors' => $vendors,
            'recentMovements' => $recentMovements,
            'supplyTypes' => PharmacySupplyType::cases(),
            'drugClasses' => DrugClass::cases(),
            'barcodeTypes' => BarcodeType::cases(),
            'medicationRoutes' => FhirMedicationRoute::cases(),
            'activeSupplyType' => $supplyTypeFilter,
        ]);
    }

    public function storeItem(StorePharmacySupplyItemRequest $request): RedirectResponse
    {
        $item = $this->service->createSupplyItem($request->validated());

        return back()->with('status', "Perbekalan farmasi {$item->name} ({$item->supplyTypeLabel()}) berhasil ditambahkan.");
    }

    public function storeVendor(StoreVendorRequest $request): RedirectResponse
    {
        $vendor = $this->service->createVendor($request->validated());

        return back()->with('status', "Pemasok / PBF {$vendor->name} ({$vendor->code}) berhasil ditambahkan.");
    }

    public function receiptsIndex(): View
    {
        $warehouse = $this->service->ensureDefaultPharmacyWarehouse();
        $warehouses = Warehouse::query()
            ->whereIn('type', ['pharmacy_warehouse', 'pharmacy_depot'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $vendors = Vendor::query()->where('is_active', true)->orderBy('name')->get();
        $items = InventoryItem::query()
            ->where('warehouse_scope', 'pharmacy')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $openOrders = PurchaseOrder::query()
            ->with(['vendor', 'items.item'])
            ->whereIn('status', ['ordered', 'partially_received'])
            ->latest()
            ->get();
        $receipts = GoodsReceipt::query()
            ->with(['vendor', 'warehouse', 'purchaseOrder', 'items.item'])
            ->latest()
            ->limit(25)
            ->get();

        return view('procurement::gudang_farmasi.receipts.index', [
            'defaultWarehouse' => $warehouse,
            'warehouses' => $warehouses,
            'vendors' => $vendors,
            'items' => $items,
            'openOrders' => $openOrders,
            'receipts' => $receipts,
        ]);
    }

    public function storeReceipt(StoreGoodsReceiptRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $grn = $this->service->receiveGoods(
            warehouseId: $validated['warehouse_id'],
            vendorId: $validated['vendor_id'],
            items: $validated['items'],
            actorId: (string) $request->user()->id,
            purchaseOrderId: $validated['purchase_order_id'] ?? null,
            vendorInvoiceNumber: $validated['vendor_invoice_number'] ?? null,
        );

        return redirect()
            ->route('gudang_farmasi.procurement.receipts.index')
            ->with('status', "Penerimaan barang {$grn->grn_number} berhasil disimpan dan stok batch diperbarui.");
    }

    public function opnamesIndex(): View
    {
        $warehouse = $this->service->ensureDefaultPharmacyWarehouse();
        $batches = StockBatch::query()
            ->with('item')
            ->where('warehouse_id', $warehouse->id)
            ->whereHas('item', static fn ($q) => $q->where('warehouse_scope', 'pharmacy'))
            ->orderBy('expired_date')
            ->get();
        $opnames = StockOpname::query()
            ->with(['warehouse', 'conductor', 'items'])
            ->where('warehouse_id', $warehouse->id)
            ->latest('opname_date')
            ->latest()
            ->limit(25)
            ->get();

        return view('procurement::gudang_farmasi.opnames.index', [
            'warehouse' => $warehouse,
            'batches' => $batches,
            'opnames' => $opnames,
        ]);
    }

    public function storeOpname(StoreStockOpnameRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $opname = $this->service->createStockOpname(
            warehouseId: $validated['warehouse_id'],
            opnameDate: $validated['opname_date'],
            conductedBy: (string) $request->user()->id,
            witness1Name: $validated['witness_1_name'],
            supervisorName: $validated['supervisor_name'],
            entries: $validated['entries'],
            witness2Name: $validated['witness_2_name'] ?? null,
            baTitle: $validated['ba_title'] ?? null,
            adjustmentNotes: $validated['adjustment_notes'] ?? null,
            finalizeImmediately: (bool) ($validated['finalize_immediately'] ?? false),
        );

        return redirect()
            ->route('gudang_farmasi.procurement.opnames.berita_acara', $opname)
            ->with('status', "Stock Opname {$opname->opname_number} & Berita Acara {$opname->ba_number} berhasil diterbitkan.");
    }

    public function showBeritaAcara(StockOpname $stockOpname): View
    {
        $stockOpname->load(['warehouse', 'conductor', 'finalizer', 'items.item']);

        return view('procurement::gudang_farmasi.opnames.berita_acara', [
            'opname' => $stockOpname,
            'totalVarianceValue' => (float) $stockOpname->items->sum('variance_value'),
            'totalDiscrepancyItems' => $stockOpname->items->filter(static fn ($i): bool => (float) $i->variance_qty !== 0.0)->count(),
        ]);
    }

    public function finalizeOpname(Request $request, StockOpname $stockOpname): RedirectResponse
    {
        $this->service->finalizeStockOpname($stockOpname, (string) $request->user()->id);

        return redirect()
            ->route('gudang_farmasi.procurement.opnames.berita_acara', $stockOpname)
            ->with('status', "Berita Acara {$stockOpname->ba_number} telah difinalisasi dan stok sistem disesuaikan.");
    }
}
