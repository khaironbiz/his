<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangFarmasi;

use App\Modules\Procurement\Domain\Enums\ManufacturerType;
use App\Modules\Procurement\Http\Requests\SaveManufacturerRequest;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Services\ManufacturerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class ManufacturerController extends Controller
{
    public function __construct(
        private readonly ManufacturerService $service,
    ) {}

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? $request->query('q') : '';
        $type = is_string($request->query('type')) ? $request->query('type') : null;

        return view('procurement::gudang_farmasi.manufacturers.index', [
            'manufacturers' => $this->service->listAll($search, $type),
            'types' => ManufacturerType::cases(),
            'search' => $search,
            'activeType' => $type,
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json([
                'data' => [],
                'meta' => ['min_length' => 3],
            ]);
        }

        return response()->json([
            'data' => $this->service->searchActive($q, 20),
            'meta' => ['min_length' => 3],
        ]);
    }

    public function store(SaveManufacturerRequest $request): RedirectResponse
    {
        $manufacturer = $this->service->create($request->validated());

        return redirect()
            ->route('gudang_farmasi.procurement.manufacturers.index')
            ->with('status', "Manufacturer {$manufacturer->name} ({$manufacturer->code}) berhasil ditambahkan.");
    }

    public function update(SaveManufacturerRequest $request, Manufacturer $manufacturer): RedirectResponse
    {
        $updated = $this->service->update($manufacturer, $request->validated());

        return redirect()
            ->route('gudang_farmasi.procurement.manufacturers.index')
            ->with('status', "Manufacturer {$updated->name} ({$updated->code}) berhasil diperbarui.");
    }

    public function toggle(Manufacturer $manufacturer): RedirectResponse
    {
        $updated = $this->service->toggleStatus($manufacturer);
        $label = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('gudang_farmasi.procurement.manufacturers.index')
            ->with('status', "Manufacturer {$updated->name} berhasil {$label}.");
    }
}
