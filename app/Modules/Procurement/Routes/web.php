<?php

declare(strict_types=1);

use App\Modules\Procurement\Http\Controllers\GudangFarmasi\ItemCategoryController as GudangFarmasiCategoryController;
use App\Modules\Procurement\Http\Controllers\GudangFarmasi\ManufacturerController;
use App\Modules\Procurement\Http\Controllers\GudangFarmasi\PharmacyWarehouseController;
use App\Modules\Procurement\Http\Controllers\GudangFarmasi\PurchaseRequisitionController as GudangFarmasiRequisitionController;
use App\Modules\Procurement\Http\Controllers\GudangFarmasi\SkuController as GudangFarmasiSkuController;
use App\Modules\Procurement\Http\Controllers\GudangFarmasi\VendorController as GudangFarmasiVendorController;
use App\Modules\Procurement\Http\Controllers\GudangGizi\ItemCategoryController as GudangGiziCategoryController;
use App\Modules\Procurement\Http\Controllers\GudangGizi\NutritionWarehouseController;
use App\Modules\Procurement\Http\Controllers\GudangGizi\SkuController as GudangGiziSkuController;
use App\Modules\Procurement\Http\Controllers\GudangUmum\GeneralWarehouseController;
use App\Modules\Procurement\Http\Controllers\GudangUmum\ItemCategoryController as GudangUmumCategoryController;
use App\Modules\Procurement\Http\Controllers\GudangUmum\SkuController as GudangUmumSkuController;
use App\Modules\Procurement\Http\Controllers\OrgManager\PurchaseRequisitionController as OrgManagerRequisitionController;
use App\Modules\Procurement\Http\Controllers\Pengadaan\PurchaseOrderController as PengadaanOrderController;
use App\Modules\Procurement\Http\Controllers\Pengadaan\PurchaseRequisitionController as PengadaanRequisitionController;
use App\Modules\Procurement\Http\Controllers\Pengadaan\VendorController as PengadaanVendorController;
use Illuminate\Support\Facades\Route;

$registerSkuRoutes = static function (string $namePrefix, string $skuController, string $categoryController): void {
    Route::prefix('skus')->group(function () use ($namePrefix, $skuController): void {
        Route::get('/', [$skuController, 'index'])->name("{$namePrefix}.skus.index");
        Route::get('/lookup-barcode', [$skuController, 'lookupBarcode'])->name("{$namePrefix}.skus.lookup_barcode");
        Route::post('/', [$skuController, 'store'])->name("{$namePrefix}.skus.store");
        Route::get('/{inventoryItem}', [$skuController, 'show'])->name("{$namePrefix}.skus.show");
        Route::put('/{inventoryItem}', [$skuController, 'update'])->name("{$namePrefix}.skus.update");
        Route::patch('/{inventoryItem}/toggle', [$skuController, 'toggle'])->name("{$namePrefix}.skus.toggle");
        Route::post('/{inventoryItem}/uoms', [$skuController, 'storeUom'])->name("{$namePrefix}.skus.uoms.store");
        Route::delete('/{inventoryItem}/uoms/{itemUom}', [$skuController, 'destroyUom'])->name("{$namePrefix}.skus.uoms.destroy");
        Route::post('/{inventoryItem}/barcodes', [$skuController, 'storeBarcode'])->name("{$namePrefix}.skus.barcodes.store");
        Route::patch('/{inventoryItem}/barcodes/{barcode}/toggle', [$skuController, 'toggleBarcode'])->name("{$namePrefix}.skus.barcodes.toggle");
        Route::delete('/{inventoryItem}/barcodes/{barcode}', [$skuController, 'destroyBarcode'])->name("{$namePrefix}.skus.barcodes.destroy");
    });

    Route::prefix('categories')->group(function () use ($namePrefix, $categoryController): void {
        Route::get('/', [$categoryController, 'index'])->name("{$namePrefix}.categories.index");
        Route::post('/', [$categoryController, 'store'])->name("{$namePrefix}.categories.store");
        Route::put('/{itemCategory}', [$categoryController, 'update'])->name("{$namePrefix}.categories.update");
        Route::patch('/{itemCategory}/toggle', [$categoryController, 'toggle'])->name("{$namePrefix}.categories.toggle");
    });
};

Route::middleware('auth')->group(function () use ($registerSkuRoutes): void {
    // 1. Gudang Farmasi: Stok, Master SKU & Kategori, Pemasok (PBF), Manufacturer, PR, GRN, Stock Opname
    Route::prefix('gudang-farmasi/procurement')
        ->middleware('role:gudang_farmasi,admin')
        ->group(function () use ($registerSkuRoutes): void {
            Route::get('/stock', [PharmacyWarehouseController::class, 'stockIndex'])
                ->name('gudang_farmasi.procurement.stock.index');
            Route::post('/items', [PharmacyWarehouseController::class, 'storeItem'])
                ->name('gudang_farmasi.procurement.items.store');

            $registerSkuRoutes('gudang_farmasi.procurement', GudangFarmasiSkuController::class, GudangFarmasiCategoryController::class);

            Route::prefix('vendors')->group(function (): void {
                Route::get('/', [GudangFarmasiVendorController::class, 'index'])
                    ->name('gudang_farmasi.procurement.vendors.index');
                Route::post('/', [GudangFarmasiVendorController::class, 'store'])
                    ->name('gudang_farmasi.procurement.vendors.store');
                Route::get('/{vendor}', [GudangFarmasiVendorController::class, 'show'])
                    ->name('gudang_farmasi.procurement.vendors.show');
                Route::put('/{vendor}', [GudangFarmasiVendorController::class, 'update'])
                    ->name('gudang_farmasi.procurement.vendors.update');
                Route::patch('/{vendor}/toggle', [GudangFarmasiVendorController::class, 'toggle'])
                    ->name('gudang_farmasi.procurement.vendors.toggle');
                Route::post('/{vendor}/manufacturers', [GudangFarmasiVendorController::class, 'attachManufacturer'])
                    ->name('gudang_farmasi.procurement.vendors.manufacturers.attach');
                Route::delete('/{vendor}/manufacturers/{manufacturerId}', [GudangFarmasiVendorController::class, 'detachManufacturer'])
                    ->name('gudang_farmasi.procurement.vendors.manufacturers.detach');
            });

            Route::prefix('manufacturers')->group(function (): void {
                Route::get('/', [ManufacturerController::class, 'index'])
                    ->name('gudang_farmasi.procurement.manufacturers.index');
                Route::get('/search', [ManufacturerController::class, 'search'])
                    ->name('gudang_farmasi.procurement.manufacturers.search');
                Route::post('/', [ManufacturerController::class, 'store'])
                    ->name('gudang_farmasi.procurement.manufacturers.store');
                Route::put('/{manufacturer}', [ManufacturerController::class, 'update'])
                    ->name('gudang_farmasi.procurement.manufacturers.update');
                Route::patch('/{manufacturer}/toggle', [ManufacturerController::class, 'toggle'])
                    ->name('gudang_farmasi.procurement.manufacturers.toggle');
            });

            Route::prefix('requisitions')->group(function (): void {
                Route::get('/', [GudangFarmasiRequisitionController::class, 'index'])
                    ->name('gudang_farmasi.procurement.requisitions.index');
                Route::post('/', [GudangFarmasiRequisitionController::class, 'store'])
                    ->name('gudang_farmasi.procurement.requisitions.store');
            });

            Route::get('/receipts', [PharmacyWarehouseController::class, 'receiptsIndex'])
                ->name('gudang_farmasi.procurement.receipts.index');
            Route::post('/receipts', [PharmacyWarehouseController::class, 'storeReceipt'])
                ->name('gudang_farmasi.procurement.receipts.store');

            Route::get('/opnames', [PharmacyWarehouseController::class, 'opnamesIndex'])
                ->name('gudang_farmasi.procurement.opnames.index');
            Route::post('/opnames', [PharmacyWarehouseController::class, 'storeOpname'])
                ->name('gudang_farmasi.procurement.opnames.store');
            Route::get('/opnames/{stockOpname}/berita-acara', [PharmacyWarehouseController::class, 'showBeritaAcara'])
                ->name('gudang_farmasi.procurement.opnames.berita_acara');
            Route::post('/opnames/{stockOpname}/finalize', [PharmacyWarehouseController::class, 'finalizeOpname'])
                ->name('gudang_farmasi.procurement.opnames.finalize');
        });

    // 2. Unit Pengadaan: Manajemen Pemasok (PBF) & Review/Approval Usulan Pembelian (PR)
    Route::prefix('pengadaan/procurement')
        ->middleware('role:pengadaan,admin')
        ->group(function (): void {
            Route::prefix('vendors')->group(function (): void {
                Route::get('/', [PengadaanVendorController::class, 'index'])
                    ->name('pengadaan.procurement.vendors.index');
                Route::post('/', [PengadaanVendorController::class, 'store'])
                    ->name('pengadaan.procurement.vendors.store');
                Route::get('/{vendor}', [PengadaanVendorController::class, 'show'])
                    ->name('pengadaan.procurement.vendors.show');
                Route::put('/{vendor}', [PengadaanVendorController::class, 'update'])
                    ->name('pengadaan.procurement.vendors.update');
                Route::patch('/{vendor}/toggle', [PengadaanVendorController::class, 'toggle'])
                    ->name('pengadaan.procurement.vendors.toggle');
                Route::post('/{vendor}/manufacturers', [PengadaanVendorController::class, 'attachManufacturer'])
                    ->name('pengadaan.procurement.vendors.manufacturers.attach');
                Route::delete('/{vendor}/manufacturers/{manufacturerId}', [PengadaanVendorController::class, 'detachManufacturer'])
                    ->name('pengadaan.procurement.vendors.manufacturers.detach');
            });

            Route::prefix('requisitions')->group(function (): void {
                Route::get('/', [PengadaanRequisitionController::class, 'index'])
                    ->name('pengadaan.procurement.requisitions.index');
                Route::post('/{purchaseRequisition}/approve', [PengadaanRequisitionController::class, 'approve'])
                    ->name('pengadaan.procurement.requisitions.approve');
                Route::post('/{purchaseRequisition}/reject', [PengadaanRequisitionController::class, 'reject'])
                    ->name('pengadaan.procurement.requisitions.reject');
            });
        });

    // 2b. Pembuatan & Pengelolaan Order Pembelian (PO / Surat Pesanan) — EKSKLUSIF role `pengadaan` ONLY
    Route::prefix('pengadaan/procurement/orders')
        ->middleware('role:pengadaan')
        ->group(function (): void {
            Route::get('/', [PengadaanOrderController::class, 'index'])
                ->name('pengadaan.procurement.orders.index');
            Route::get('/items/search', [PengadaanOrderController::class, 'searchItems'])
                ->name('pengadaan.procurement.orders.items.search');
            Route::post('/', [PengadaanOrderController::class, 'store'])
                ->name('pengadaan.procurement.orders.store');
            Route::get('/{purchaseOrder}/print', [PengadaanOrderController::class, 'print'])
                ->name('pengadaan.procurement.orders.print');
            Route::post('/{purchaseOrder}/cancel', [PengadaanOrderController::class, 'cancel'])
                ->name('pengadaan.procurement.orders.cancel');
        });

    // 3. Gudang Umum: Dashboard, Master SKU & Kategori
    Route::prefix('gudang-umum/procurement')
        ->middleware('role:gudang_umum,admin')
        ->group(function () use ($registerSkuRoutes): void {
            Route::get('/', [GeneralWarehouseController::class, 'dashboard'])
                ->name('gudang_umum.procurement.dashboard');
            $registerSkuRoutes('gudang_umum.procurement', GudangUmumSkuController::class, GudangUmumCategoryController::class);
        });

    // 4. Gudang Gizi: Dashboard, Master SKU & Kategori
    Route::prefix('gudang-gizi/procurement')
        ->middleware('role:gudang_gizi,admin')
        ->group(function () use ($registerSkuRoutes): void {
            Route::get('/', [NutritionWarehouseController::class, 'dashboard'])
                ->name('gudang_gizi.procurement.dashboard');
            $registerSkuRoutes('gudang_gizi.procurement', GudangGiziSkuController::class, GudangGiziCategoryController::class);
        });

    // 5. Manager Organisasi: Scoped Approval Usulan Pembelian (PR) per Unit Organisasi Kelolaan
    Route::prefix('org-manager/procurement/requisitions')
        ->middleware('role:org_manager')
        ->group(function (): void {
            Route::get('/', [OrgManagerRequisitionController::class, 'index'])
                ->name('org_manager.procurement.requisitions.index');
            Route::post('/{purchaseRequisition}/approve', [OrgManagerRequisitionController::class, 'approve'])
                ->name('org_manager.procurement.requisitions.approve');
            Route::post('/{purchaseRequisition}/reject', [OrgManagerRequisitionController::class, 'reject'])
                ->name('org_manager.procurement.requisitions.reject');
        });
});
