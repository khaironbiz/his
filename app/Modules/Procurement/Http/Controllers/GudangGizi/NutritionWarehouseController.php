<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangGizi;

use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\Warehouse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class NutritionWarehouseController extends Controller
{
    public function dashboard(): View
    {
        $warehouses = Warehouse::query()
            ->where('type', 'nutrition_warehouse')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $itemCount = InventoryItem::query()
            ->where('warehouse_scope', 'nutrition')
            ->count();

        return view('procurement::gudang_gizi.dashboard', [
            'warehouses' => $warehouses,
            'itemCount' => $itemCount,
        ]);
    }
}
