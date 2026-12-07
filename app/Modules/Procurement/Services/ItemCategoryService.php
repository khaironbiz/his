<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Domain\Enums\WarehouseScope;
use App\Modules\Procurement\Models\ItemCategory;
use Illuminate\Database\Eloquent\Collection;

final class ItemCategoryService
{
    /**
     * @return Collection<int, ItemCategory>
     */
    public function listByScope(WarehouseScope $scope, ?string $search = null, bool $activeOnly = false): Collection
    {
        $query = ItemCategory::query()
            ->withCount('items')
            ->where('warehouse_scope', $scope->value);

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $pattern = '%'.mb_strtolower($trimmed).'%';
            $query->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(sku_prefix, \'\')) LIKE ?', [$pattern]);
            });
        }

        return $query->orderBy('name')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(WarehouseScope $scope, array $data): ItemCategory
    {
        return ItemCategory::query()->create([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'warehouse_scope' => $scope->value,
            'sku_prefix' => ! empty($data['sku_prefix'])
                ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $data['sku_prefix']) ?: '')
                : null,
            'description' => ! empty($data['description']) ? trim((string) $data['description']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ItemCategory $category, WarehouseScope $scope, array $data): ItemCategory
    {
        abort_unless($category->warehouse_scope === $scope->value, 404);

        $category->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'sku_prefix' => ! empty($data['sku_prefix'])
                ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $data['sku_prefix']) ?: '')
                : null,
            'description' => ! empty($data['description']) ? trim((string) $data['description']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $category->is_active,
        ]);

        return $category->fresh();
    }

    public function toggleStatus(ItemCategory $category, WarehouseScope $scope): ItemCategory
    {
        abort_unless($category->warehouse_scope === $scope->value, 404);

        $category->update(['is_active' => ! $category->is_active]);

        return $category->fresh();
    }
}
