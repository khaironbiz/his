<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers;

use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Modules\Procurement\Http\Requests\SaveItemCategoryRequest;
use App\Modules\Procurement\Models\ItemCategory;
use App\Modules\Procurement\Services\ItemCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

abstract class AbstractScopedItemCategoryController extends Controller
{
    public function __construct(
        protected readonly ItemCategoryService $service,
    ) {}

    abstract protected function warehouseScope(): WarehouseScope;

    abstract protected function routePrefix(): string;

    public function index(Request $request): View
    {
        $scope = $this->warehouseScope();
        $search = is_string($request->query('q')) ? $request->query('q') : '';

        return view('procurement::shared.categories.index', [
            'scope' => $scope,
            'categories' => $this->service->listByScope($scope, $search),
            'search' => $search,
            'routePrefix' => $this->routePrefix(),
        ]);
    }

    public function store(SaveItemCategoryRequest $request): RedirectResponse
    {
        $category = $this->service->create($this->warehouseScope(), $request->validated());

        return back()->with('status', "Kategori {$category->name} ({$category->code}) berhasil ditambahkan.");
    }

    public function update(SaveItemCategoryRequest $request, ItemCategory $itemCategory): RedirectResponse
    {
        $updated = $this->service->update($itemCategory, $this->warehouseScope(), $request->validated());

        return back()->with('status', "Kategori {$updated->name} berhasil diperbarui.");
    }

    public function toggle(ItemCategory $itemCategory): RedirectResponse
    {
        $updated = $this->service->toggleStatus($itemCategory, $this->warehouseScope());
        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('status', "Kategori {$updated->name} berhasil {$state}.");
    }
}
