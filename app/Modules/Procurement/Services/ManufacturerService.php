<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Contracts\ManufacturerReaderInterface;
use App\Modules\Procurement\Domain\Enums\ManufacturerType;
use App\Modules\Procurement\Models\Manufacturer;
use Illuminate\Database\Eloquent\Collection;

final class ManufacturerService implements ManufacturerReaderInterface
{
    /**
     * @return Collection<int, Manufacturer>
     */
    public function listAll(?string $search = null, ?string $type = null): Collection
    {
        $query = Manufacturer::query()->with(['vendorManufacturers.vendor']);

        if (is_string($type) && in_array($type, ManufacturerType::values(), true)) {
            $query->where('type', $type);
        }

        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $pattern = '%'.mb_strtolower($trimmed).'%';
            $query->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(bpom_code, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(satusehat_org_id, \'\')) LIKE ?', [$pattern]);
            });
        }

        return $query->orderBy('name')->get();
    }

    /**
     * @return list<array{
     *     id: string,
     *     code: string,
     *     name: string,
     *     type: string,
     *     type_label: string,
     *     satusehat_org_id: ?string,
     *     country_code: string,
     *     country: string
     * }>
     */
    public function searchActive(string $keyword, int $limit = 20): array
    {
        $trimmed = trim($keyword);
        if (mb_strlen($trimmed) < 3) {
            return [];
        }

        $pattern = '%'.mb_strtolower($trimmed).'%';

        return Manufacturer::query()
            ->where('is_active', true)
            ->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(bpom_code, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(static fn (Manufacturer $mfr): array => [
                'id' => (string) $mfr->id,
                'code' => (string) $mfr->code,
                'name' => (string) $mfr->name,
                'type' => (string) $mfr->type,
                'type_label' => $mfr->typeLabel(),
                'satusehat_org_id' => $mfr->satusehat_org_id,
                'country_code' => (string) $mfr->country_code,
                'country' => (string) $mfr->country,
            ])
            ->values()
            ->all();
    }

    public function findById(string $id): ?array
    {
        /** @var Manufacturer|null $mfr */
        $mfr = Manufacturer::query()->find($id);

        if ($mfr === null) {
            return null;
        }

        return [
            'id' => (string) $mfr->id,
            'code' => (string) $mfr->code,
            'name' => (string) $mfr->name,
            'satusehat_org_id' => $mfr->satusehat_org_id,
            'country_code' => (string) $mfr->country_code,
            'country' => (string) $mfr->country,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Manufacturer
    {
        return Manufacturer::query()->create([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'type' => (string) ($data['type'] ?? ManufacturerType::PHARMA->value),
            'satusehat_org_id' => ! empty($data['satusehat_org_id']) ? trim((string) $data['satusehat_org_id']) : null,
            'country_code' => strtoupper(trim((string) ($data['country_code'] ?? 'ID'))),
            'country' => trim((string) ($data['country'] ?? 'Indonesia')),
            'bpom_code' => ! empty($data['bpom_code']) ? strtoupper(trim((string) $data['bpom_code'])) : null,
            'address' => ! empty($data['address']) ? trim((string) $data['address']) : null,
            'phone' => ! empty($data['phone']) ? trim((string) $data['phone']) : null,
            'email' => ! empty($data['email']) ? trim((string) $data['email']) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Manufacturer $manufacturer, array $data): Manufacturer
    {
        $manufacturer->update([
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'type' => (string) ($data['type'] ?? $manufacturer->type),
            'satusehat_org_id' => ! empty($data['satusehat_org_id']) ? trim((string) $data['satusehat_org_id']) : null,
            'country_code' => strtoupper(trim((string) ($data['country_code'] ?? $manufacturer->country_code ?? 'ID'))),
            'country' => trim((string) ($data['country'] ?? $manufacturer->country ?? 'Indonesia')),
            'bpom_code' => ! empty($data['bpom_code']) ? strtoupper(trim((string) $data['bpom_code'])) : null,
            'address' => ! empty($data['address']) ? trim((string) $data['address']) : null,
            'phone' => ! empty($data['phone']) ? trim((string) $data['phone']) : null,
            'email' => ! empty($data['email']) ? trim((string) $data['email']) : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $manufacturer->is_active,
        ]);

        return $manufacturer->fresh();
    }

    public function toggleStatus(Manufacturer $manufacturer): Manufacturer
    {
        $manufacturer->update(['is_active' => ! $manufacturer->is_active]);

        return $manufacturer->fresh();
    }
}
