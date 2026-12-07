<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Contracts\VendorReaderInterface;
use App\Modules\Procurement\Domain\Enums\VendorDistributionType;
use App\Modules\Procurement\Domain\Enums\VendorType;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\VendorManufacturer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VendorService implements VendorReaderInterface
{
    /**
     * @return Collection<int, Vendor>
     */
    public function listAll(?string $search = null, ?string $type = null, ?bool $activeOnly = null): Collection
    {
        $query = Vendor::query()
            ->with(['vendorManufacturers.manufacturer']);

        if (is_string($type) && in_array($type, VendorType::values(), true)) {
            $query->where('type', $type);
        }

        if ($activeOnly === true) {
            $query->where('is_active', true);
        }

        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $pattern = '%'.mb_strtolower($trimmed).'%';
            $query->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(pbf_license_number, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(npwp, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(city, \'\')) LIKE ?', [$pattern]);
            });
        }

        return $query->orderBy('name')->get();
    }

    public function findById(string $id): ?array
    {
        /** @var Vendor|null $vendor */
        $vendor = Vendor::query()->find($id);

        if ($vendor === null) {
            return null;
        }

        return [
            'id' => (string) $vendor->id,
            'code' => (string) $vendor->code,
            'name' => (string) $vendor->name,
            'type' => (string) $vendor->type,
            'payment_term_days' => (int) ($vendor->payment_term_days ?? 30),
            'is_active' => (bool) $vendor->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Vendor
    {
        return DB::transaction(function () use ($data): Vendor {
            /** @var Vendor $vendor */
            $vendor = Vendor::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'type' => (string) ($data['type'] ?? VendorType::PBF->value),
                'npwp' => $this->nullableTrim($data['npwp'] ?? null),
                'nib' => $this->nullableTrim($data['nib'] ?? null),
                'pbf_license_number' => $this->nullableTrim($data['pbf_license_number'] ?? null),
                'pbf_license_expired_at' => ! empty($data['pbf_license_expired_at']) ? $data['pbf_license_expired_at'] : null,
                'cdob_certificate_number' => $this->nullableTrim($data['cdob_certificate_number'] ?? null),
                'cdob_expired_at' => ! empty($data['cdob_expired_at']) ? $data['cdob_expired_at'] : null,
                'pharmacist_name' => $this->nullableTrim($data['pharmacist_name'] ?? null),
                'pharmacist_sipa' => $this->nullableTrim($data['pharmacist_sipa'] ?? null),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'city' => $this->nullableTrim($data['city'] ?? null),
                'province' => $this->nullableTrim($data['province'] ?? null),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'email' => $this->nullableTrim($data['email'] ?? null),
                'contact_person_name' => $this->nullableTrim($data['contact_person_name'] ?? null),
                'contact_person_phone' => $this->nullableTrim($data['contact_person_phone'] ?? null),
                'payment_term_days' => (int) ($data['payment_term_days'] ?? 30),
                'bank_name' => $this->nullableTrim($data['bank_name'] ?? null),
                'bank_account_number' => $this->nullableTrim($data['bank_account_number'] ?? null),
                'bank_account_holder' => $this->nullableTrim($data['bank_account_holder'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            if (! empty($data['manufacturer_ids']) && is_array($data['manufacturer_ids'])) {
                foreach (array_unique($data['manufacturer_ids']) as $mfrId) {
                    if (is_string($mfrId) && $mfrId !== '') {
                        $this->attachManufacturer($vendor, [
                            'manufacturer_id' => $mfrId,
                            'distribution_type' => VendorDistributionType::AUTHORIZED->value,
                            'is_active' => true,
                        ]);
                    }
                }
            }

            return $vendor->load('vendorManufacturers.manufacturer');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Vendor $vendor, array $data): Vendor
    {
        $vendor->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'type' => (string) ($data['type'] ?? $vendor->type),
            'npwp' => $this->nullableTrim($data['npwp'] ?? null),
            'nib' => $this->nullableTrim($data['nib'] ?? null),
            'pbf_license_number' => $this->nullableTrim($data['pbf_license_number'] ?? null),
            'pbf_license_expired_at' => ! empty($data['pbf_license_expired_at']) ? $data['pbf_license_expired_at'] : null,
            'cdob_certificate_number' => $this->nullableTrim($data['cdob_certificate_number'] ?? null),
            'cdob_expired_at' => ! empty($data['cdob_expired_at']) ? $data['cdob_expired_at'] : null,
            'pharmacist_name' => $this->nullableTrim($data['pharmacist_name'] ?? null),
            'pharmacist_sipa' => $this->nullableTrim($data['pharmacist_sipa'] ?? null),
            'address' => $this->nullableTrim($data['address'] ?? null),
            'city' => $this->nullableTrim($data['city'] ?? null),
            'province' => $this->nullableTrim($data['province'] ?? null),
            'phone' => $this->nullableTrim($data['phone'] ?? null),
            'email' => $this->nullableTrim($data['email'] ?? null),
            'contact_person_name' => $this->nullableTrim($data['contact_person_name'] ?? null),
            'contact_person_phone' => $this->nullableTrim($data['contact_person_phone'] ?? null),
            'payment_term_days' => (int) ($data['payment_term_days'] ?? $vendor->payment_term_days ?? 30),
            'bank_name' => $this->nullableTrim($data['bank_name'] ?? null),
            'bank_account_number' => $this->nullableTrim($data['bank_account_number'] ?? null),
            'bank_account_holder' => $this->nullableTrim($data['bank_account_holder'] ?? null),
            'notes' => $this->nullableTrim($data['notes'] ?? null),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $vendor->is_active,
        ]);

        return $vendor->fresh(['vendorManufacturers.manufacturer']);
    }

    public function toggleStatus(Vendor $vendor): Vendor
    {
        $vendor->update(['is_active' => ! $vendor->is_active]);

        return $vendor->fresh();
    }

    /**
     * Daftarkan atau perbarui pemetaan Manufacturer yang didistribusikan oleh Pemasok (PBF).
     *
     * @param  array<string, mixed>  $data
     */
    public function attachManufacturer(Vendor $vendor, array $data): VendorManufacturer
    {
        $manufacturerId = (string) $data['manufacturer_id'];
        /** @var Manufacturer|null $manufacturer */
        $manufacturer = Manufacturer::query()->find($manufacturerId);
        if ($manufacturer === null) {
            throw ValidationException::withMessages([
                'manufacturer_id' => 'Manufacturer tidak ditemukan pada tenant aktif.',
            ]);
        }

        return DB::transaction(function () use ($vendor, $manufacturerId, $data): VendorManufacturer {
            $isPrimary = (bool) ($data['is_primary'] ?? false);

            if ($isPrimary) {
                VendorManufacturer::query()
                    ->where('manufacturer_id', $manufacturerId)
                    ->where('vendor_id', '!=', $vendor->id)
                    ->update(['is_primary' => false]);
            }

            /** @var VendorManufacturer $mapping */
            $mapping = VendorManufacturer::query()->updateOrCreate(
                [
                    'vendor_id' => $vendor->id,
                    'manufacturer_id' => $manufacturerId,
                ],
                [
                    'distribution_type' => (string) ($data['distribution_type'] ?? VendorDistributionType::AUTHORIZED->value),
                    'appointment_letter_number' => $this->nullableTrim($data['appointment_letter_number'] ?? null),
                    'valid_from' => ! empty($data['valid_from']) ? $data['valid_from'] : null,
                    'valid_until' => ! empty($data['valid_until']) ? $data['valid_until'] : null,
                    'default_discount_pct' => (float) ($data['default_discount_pct'] ?? 0),
                    'lead_time_days' => isset($data['lead_time_days']) && $data['lead_time_days'] !== '' ? (int) $data['lead_time_days'] : null,
                    'is_primary' => $isPrimary,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                ],
            );

            return $mapping->load('manufacturer', 'vendor');
        });
    }

    public function detachManufacturer(Vendor $vendor, string $manufacturerId): void
    {
        VendorManufacturer::query()
            ->where('vendor_id', $vendor->id)
            ->where('manufacturer_id', $manufacturerId)
            ->delete();
    }

    /**
     * Memeriksa apakah Pemasok (PBF) merupakan distributor aktif & valid untuk Manufacturer tertentu.
     */
    public function isActiveDistributorFor(string $vendorId, string $manufacturerId): bool
    {
        $today = CarbonImmutable::today()->toDateString();

        return VendorManufacturer::query()
            ->where('vendor_id', $vendorId)
            ->where('manufacturer_id', $manufacturerId)
            ->where('is_active', true)
            ->where(static function ($q) use ($today): void {
                $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today);
            })
            ->where(static function ($q) use ($today): void {
                $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today);
            })
            ->exists();
    }

    /**
     * Mengambil daftar pemetaan PBF distributor aktif untuk suatu Manufacturer (prioritas `is_primary` dulu).
     *
     * @return Collection<int, VendorManufacturer>
     */
    public function activeDistributorsForManufacturer(string $manufacturerId): Collection
    {
        $today = CarbonImmutable::today()->toDateString();

        return VendorManufacturer::query()
            ->with('vendor')
            ->where('manufacturer_id', $manufacturerId)
            ->where('is_active', true)
            ->where(static function ($q) use ($today): void {
                $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today);
            })
            ->where(static function ($q) use ($today): void {
                $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today);
            })
            ->whereHas('vendor', static fn ($q) => $q->where('is_active', true))
            ->orderByDesc('is_primary')
            ->orderBy('lead_time_days')
            ->get();
    }

    /**
     * Mengambil ID manufacturer aktif yang didistribusikan oleh vendor tertentu.
     *
     * @return list<string>
     */
    public function activeManufacturerIdsForVendor(string $vendorId): array
    {
        $today = CarbonImmutable::today()->toDateString();

        return VendorManufacturer::query()
            ->where('vendor_id', $vendorId)
            ->where('is_active', true)
            ->where(static function ($q) use ($today): void {
                $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today);
            })
            ->where(static function ($q) use ($today): void {
                $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today);
            })
            ->pluck('manufacturer_id')
            ->map(static fn ($id): string => (string) $id)
            ->values()
            ->all();
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
