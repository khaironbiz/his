<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Contracts\KfaSubstanceCatalogInterface;
use App\Modules\Master\Models\CodeSystem;
use App\Modules\Master\Models\TerminologyConcept;
use Illuminate\Database\Eloquent\Collection;

final class KfaSubstanceService implements KfaSubstanceCatalogInterface
{
    public const PARENT_CODE_BZA = 'BZA';

    public function ensureKfaCodeSystem(): CodeSystem
    {
        return CodeSystem::query()->firstOrCreate(
            ['code' => 'KFA'],
            [
                'uri' => 'http://sys-ids.kemkes.go.id/kfa',
                'name' => 'Kamus Farmasi & Alkes (Kemenkes)',
            ],
        );
    }

    /**
     * @return Collection<int, TerminologyConcept>
     */
    public function listAll(?string $search = null): Collection
    {
        $kfa = $this->ensureKfaCodeSystem();

        $query = TerminologyConcept::query()
            ->where('code_system_id', $kfa->id)
            ->where('parent_code', self::PARENT_CODE_BZA);

        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $pattern = '%'.mb_strtolower($trimmed).'%';
            $query->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(display) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(definition, \'\')) LIKE ?', [$pattern]);
            });
        }

        return $query->orderBy('display')->get();
    }

    public function listActive(?string $search = null, int $limit = 200): array
    {
        $kfa = $this->ensureKfaCodeSystem();

        $query = TerminologyConcept::query()
            ->where('code_system_id', $kfa->id)
            ->where('parent_code', self::PARENT_CODE_BZA)
            ->where('is_active', true);

        $trimmed = trim((string) $search);
        if ($trimmed !== '') {
            $pattern = '%'.mb_strtolower($trimmed).'%';
            $query->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(display) LIKE ?', [$pattern]);
            });
        }

        return $query->orderBy('display')
            ->limit($limit)
            ->get()
            ->map(fn (TerminologyConcept $concept): array => $this->toArray($concept))
            ->values()
            ->all();
    }

    public function findById(string $id): ?array
    {
        $kfa = $this->ensureKfaCodeSystem();

        /** @var TerminologyConcept|null $concept */
        $concept = TerminologyConcept::query()
            ->where('code_system_id', $kfa->id)
            ->where('parent_code', self::PARENT_CODE_BZA)
            ->find($id);

        return $concept !== null ? $this->toArray($concept) : null;
    }

    public function findByCode(string $code): ?array
    {
        $trimmed = trim($code);
        if ($trimmed === '') {
            return null;
        }

        $kfa = $this->ensureKfaCodeSystem();

        /** @var TerminologyConcept|null $concept */
        $concept = TerminologyConcept::query()
            ->where('code_system_id', $kfa->id)
            ->where('parent_code', self::PARENT_CODE_BZA)
            ->where('code', $trimmed)
            ->first();

        return $concept !== null ? $this->toArray($concept) : null;
    }

    /**
     * @return array{
     *     id: string,
     *     code: string,
     *     display: string,
     *     substance_code: ?string,
     *     atc_code: ?string,
     *     default_uom: string
     * }
     */
    private function toArray(TerminologyConcept $concept): array
    {
        $attrs = is_array($concept->attributes) ? $concept->attributes : [];

        return [
            'id' => (string) $concept->id,
            'code' => (string) $concept->code,
            'display' => (string) $concept->display,
            'substance_code' => isset($attrs['substance_code']) && $attrs['substance_code'] !== ''
                ? (string) $attrs['substance_code']
                : null,
            'atc_code' => isset($attrs['atc_code']) && $attrs['atc_code'] !== ''
                ? (string) $attrs['atc_code']
                : null,
            'default_uom' => ! empty($attrs['default_uom']) ? (string) $attrs['default_uom'] : 'mg',
        ];
    }

    /**
     * @param  array{
     *     code: string,
     *     display: string,
     *     definition?: ?string,
     *     substance_code?: ?string,
     *     atc_code?: ?string,
     *     default_uom?: ?string,
     *     is_active?: bool
     * }  $data
     */
    public function create(array $data): TerminologyConcept
    {
        $kfa = $this->ensureKfaCodeSystem();

        return TerminologyConcept::query()->create([
            'code_system_id' => $kfa->id,
            'code' => trim($data['code']),
            'display' => trim($data['display']),
            'definition' => ! empty($data['definition']) ? trim((string) $data['definition']) : null,
            'parent_code' => self::PARENT_CODE_BZA,
            'attributes' => [
                'kfa_type' => 'bza',
                'substance_code' => ! empty($data['substance_code']) ? strtoupper(trim((string) $data['substance_code'])) : null,
                'atc_code' => ! empty($data['atc_code']) ? strtoupper(trim((string) $data['atc_code'])) : null,
                'default_uom' => ! empty($data['default_uom']) ? trim((string) $data['default_uom']) : 'mg',
            ],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * @param  array{
     *     code: string,
     *     display: string,
     *     definition?: ?string,
     *     substance_code?: ?string,
     *     atc_code?: ?string,
     *     default_uom?: ?string,
     *     is_active?: bool
     * }  $data
     */
    public function update(TerminologyConcept $concept, array $data): TerminologyConcept
    {
        $existingAttrs = is_array($concept->attributes) ? $concept->attributes : [];

        $concept->update([
            'code' => trim($data['code']),
            'display' => trim($data['display']),
            'definition' => ! empty($data['definition']) ? trim((string) $data['definition']) : null,
            'attributes' => array_merge($existingAttrs, [
                'kfa_type' => 'bza',
                'substance_code' => ! empty($data['substance_code']) ? strtoupper(trim((string) $data['substance_code'])) : null,
                'atc_code' => ! empty($data['atc_code']) ? strtoupper(trim((string) $data['atc_code'])) : null,
                'default_uom' => ! empty($data['default_uom']) ? trim((string) $data['default_uom']) : 'mg',
            ]),
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $concept->is_active,
        ]);

        return $concept->fresh();
    }

    public function toggleStatus(TerminologyConcept $concept): TerminologyConcept
    {
        $concept->update(['is_active' => ! $concept->is_active]);

        return $concept->fresh();
    }
}
