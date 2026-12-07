<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers;

use App\Modules\Pharmacy\Contracts\MedicationCatalogReaderInterface;
use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Enums\StorageCondition;
use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Modules\Procurement\Http\Requests\SaveItemBarcodeRequest;
use App\Modules\Procurement\Http\Requests\SaveItemUomRequest;
use App\Modules\Procurement\Http\Requests\SaveSkuRequest;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Modules\Procurement\Models\ItemUom;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Services\ItemCategoryService;
use App\Modules\Procurement\Services\SkuCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

abstract class AbstractScopedSkuController extends Controller
{
    public function __construct(
        protected readonly SkuCatalogService $skuService,
        protected readonly ItemCategoryService $categoryService,
        protected readonly MedicationCatalogReaderInterface $medicationCatalog,
    ) {}

    abstract protected function warehouseScope(): WarehouseScope;

    abstract protected function routePrefix(): string;

    abstract protected function categoryRoutePrefix(): string;

    public function index(Request $request): View
    {
        $scope = $this->warehouseScope();
        $search = is_string($request->query('q')) ? $request->query('q') : '';
        $categoryId = is_string($request->query('category_id')) ? $request->query('category_id') : '';
        $status = is_string($request->query('status')) ? $request->query('status') : '';

        $items = $this->skuService->listByScope(
            scope: $scope,
            search: $search,
            categoryId: $categoryId !== '' ? $categoryId : null,
            status: $status !== '' ? $status : null,
        );

        $categories = $this->categoryService->listByScope($scope, activeOnly: true);
        $manufacturers = $scope === WarehouseScope::PHARMACY
            ? Manufacturer::query()->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('procurement::shared.skus.index', [
            'scope' => $scope,
            'items' => $items,
            'categories' => $categories,
            'manufacturers' => $manufacturers,
            'supplyTypes' => $scope === WarehouseScope::PHARMACY ? PharmacySupplyType::cases() : [],
            'storageConditions' => StorageCondition::cases(),
            'drugClasses' => DrugClass::cases(),
            'search' => $search,
            'activeCategoryId' => $categoryId,
            'activeStatus' => $status,
            'routePrefix' => $this->routePrefix(),
            'categoryRoutePrefix' => $this->categoryRoutePrefix(),
            'bzaSearchUrl' => route('master.kfa_substances.search'),
        ]);
    }

    public function show(InventoryItem $inventoryItem): View
    {
        $scope = $this->warehouseScope();
        abort_unless($inventoryItem->warehouse_scope === $scope->value, 404);

        $inventoryItem->load(['category', 'manufacturer', 'uoms', 'barcodes']);
        $categories = $this->categoryService->listByScope($scope, activeOnly: true);
        $manufacturers = $scope === WarehouseScope::PHARMACY
            ? Manufacturer::query()->where('is_active', true)->orderBy('name')->get()
            : collect();

        $kfaMeta = $scope === WarehouseScope::PHARMACY
            ? ($this->medicationCatalog->getByInventoryItemIds([(string) $inventoryItem->id])[(string) $inventoryItem->id] ?? null)
            : null;

        return view('procurement::shared.skus.show', [
            'scope' => $scope,
            'item' => $inventoryItem,
            'hasHistory' => $inventoryItem->hasTransactionHistory(),
            'categories' => $categories,
            'manufacturers' => $manufacturers,
            'storageConditions' => StorageCondition::cases(),
            'barcodeTypes' => BarcodeType::cases(),
            'drugClasses' => DrugClass::cases(),
            'kfaMeta' => $kfaMeta,
            'routePrefix' => $this->routePrefix(),
        ]);
    }

    public function store(SaveSkuRequest $request): RedirectResponse
    {
        $item = $this->skuService->create($this->warehouseScope(), $request->validated());

        return redirect()
            ->route($this->routePrefix().'.show', $item)
            ->with('status', "SKU {$item->sku} ({$item->name}) berhasil dibuat. Anda dapat menambahkan Multi-UOM & Multi-Barcode di bawah.");
    }

    public function update(SaveSkuRequest $request, InventoryItem $inventoryItem): RedirectResponse
    {
        $updated = $this->skuService->update($inventoryItem, $this->warehouseScope(), $request->validated());

        return back()->with('status', "Master SKU {$updated->sku} ({$updated->name}) berhasil diperbarui.");
    }

    public function toggle(InventoryItem $inventoryItem): RedirectResponse
    {
        $updated = $this->skuService->toggleStatus($inventoryItem, $this->warehouseScope());
        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('status', "SKU {$updated->sku} berhasil {$state}.");
    }

    public function storeUom(SaveItemUomRequest $request, InventoryItem $inventoryItem): RedirectResponse
    {
        $uom = $this->skuService->saveUom($inventoryItem, $this->warehouseScope(), $request->validated());

        return back()->with('status', "Konversi satuan 1 {$uom->uom_name} = {$uom->conversion_factor} {$inventoryItem->base_uom} berhasil disimpan.");
    }

    public function destroyUom(InventoryItem $inventoryItem, ItemUom $itemUom): RedirectResponse
    {
        $this->skuService->deleteUom($inventoryItem, $this->warehouseScope(), $itemUom);

        return back()->with('status', 'Konversi satuan UOM berhasil dihapus.');
    }

    public function storeBarcode(SaveItemBarcodeRequest $request, InventoryItem $inventoryItem): RedirectResponse
    {
        $barcode = $this->skuService->saveBarcode($inventoryItem, $this->warehouseScope(), $request->validated());

        return back()->with('status', "Barcode {$barcode->barcode_value} ({$barcode->pack_uom}) berhasil ditambahkan.");
    }

    public function toggleBarcode(InventoryItem $inventoryItem, InventoryItemBarcode $barcode): RedirectResponse
    {
        $updated = $this->skuService->toggleBarcode($inventoryItem, $this->warehouseScope(), $barcode);
        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('status', "Barcode {$updated->barcode_value} berhasil {$state}.");
    }

    public function destroyBarcode(InventoryItem $inventoryItem, InventoryItemBarcode $barcode): RedirectResponse
    {
        $this->skuService->deleteBarcode($inventoryItem, $this->warehouseScope(), $barcode);

        return back()->with('status', 'Barcode kemasan berhasil dihapus.');
    }

    public function lookupBarcode(Request $request): JsonResponse
    {
        $code = trim((string) $request->query('code', ''));
        $result = $this->skuService->lookupByBarcode($this->warehouseScope(), $code);

        if ($result === null) {
            return response()->json(['data' => null], 404);
        }

        return response()->json(['data' => $result]);
    }
}
