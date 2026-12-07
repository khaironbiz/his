<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangUmum;

use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\Warehouse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class GeneralWarehouseController extends Controller
{
    public function dashboard(): View
    {
        $warehouses = Warehouse::query()
            ->where('type', 'general_warehouse')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $itemCount = InventoryItem::query()
            ->where('warehouse_scope', 'general')
            ->count();

        return view('procurement::gudang_umum.dashboard', [
            'warehouses' => $warehouses,
            'itemCount' => $itemCount,
        ]);
    }
}
