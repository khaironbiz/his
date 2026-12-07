<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\GudangFarmasi;

use App\Modules\Procurement\Domain\Enums\VendorDistributionType;
use App\Modules\Procurement\Domain\Enums\VendorType;
use App\Modules\Procurement\Http\Requests\SaveVendorManufacturerRequest;
use App\Modules\Procurement\Http\Requests\SaveVendorRequest;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Services\VendorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class VendorController extends Controller
{
    public function __construct(
        private readonly VendorService $service,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->query('q');
        $type = $request->query('type');

        $vendors = $this->service->listAll(
            search: is_string($search) ? $search : null,
            type: is_string($type) ? $type : null,
        );

        $manufacturers = Manufacturer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('procurement::gudang_farmasi.vendors.index', [
            'vendors' => $vendors,
            'manufacturers' => $manufacturers,
            'vendorTypes' => VendorType::cases(),
            'activeType' => is_string($type) ? $type : '',
            'search' => is_string($search) ? $search : '',
            'routePrefix' => 'gudang_farmasi.procurement.vendors',
            'roleLabel' => 'Gudang Farmasi',
        ]);
    }

    public function show(Vendor $vendor): View
    {
        $vendor->load(['vendorManufacturers.manufacturer']);
        $manufacturers = Manufacturer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('procurement::gudang_farmasi.vendors.show', [
            'vendor' => $vendor,
            'manufacturers' => $manufacturers,
            'vendorTypes' => VendorType::cases(),
            'distributionTypes' => VendorDistributionType::cases(),
            'routePrefix' => 'gudang_farmasi.procurement.vendors',
            'roleLabel' => 'Gudang Farmasi',
        ]);
    }

    public function store(SaveVendorRequest $request): RedirectResponse
    {
        $vendor = $this->service->create($request->validated());

        return redirect()
            ->route('gudang_farmasi.procurement.vendors.show', $vendor)
            ->with('status', "Pemasok / PBF {$vendor->name} ({$vendor->code}) berhasil ditambahkan. Silakan kelola daftar Manufacturer yang didistribusikan.");
    }

    public function update(SaveVendorRequest $request, Vendor $vendor): RedirectResponse
    {
        $updated = $this->service->update($vendor, $request->validated());

        return back()->with('status', "Data pemasok {$updated->name} ({$updated->code}) berhasil diperbarui.");
    }

    public function toggle(Vendor $vendor): RedirectResponse
    {
        $updated = $this->service->toggleStatus($vendor);
        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('status', "Pemasok {$updated->name} berhasil {$state}.");
    }

    public function attachManufacturer(SaveVendorManufacturerRequest $request, Vendor $vendor): RedirectResponse
    {
        $mapping = $this->service->attachManufacturer($vendor, $request->validated());

        return back()->with('status', "Manufacturer {$mapping->manufacturer?->name} berhasil dipetakan ke pemasok {$vendor->name}.");
    }

    public function detachManufacturer(Vendor $vendor, string $manufacturerId): RedirectResponse
    {
        $this->service->detachManufacturer($vendor, $manufacturerId);

        return back()->with('status', "Pemetaan manufacturer berhasil dihapus dari pemasok {$vendor->name}.");
    }
}
