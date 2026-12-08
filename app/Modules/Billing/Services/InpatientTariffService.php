<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface;
use App\Modules\Billing\Domain\DTOs\InpatientRoomTariffDto;
use App\Modules\Billing\Domain\DTOs\SaveInpatientTariffDto;
use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Billing\Models\Tariff;
use App\Modules\Billing\Models\TariffCategory;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InpatientTariffService implements InpatientRoomTariffReaderInterface
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function ensureAccommodationCategory(): TariffCategory
    {
        /** @var TariffCategory $category */
        $category = TariffCategory::query()->firstOrCreate(
            ['code' => TariffCategory::CODE_ACCOMMODATION],
            ['name' => 'Akomodasi Kamar Rawat Inap'],
        );

        return $category;
    }

    /**
     * List all inpatient accommodation tariffs (active and inactive) for admin management.
     *
     * @return Collection<int, Tariff>
     */
    public function listAll(?InpatientCareClass $careClass = null, ?bool $onlyActive = null): Collection
    {
        $category = TariffCategory::query()
            ->where('code', TariffCategory::CODE_ACCOMMODATION)
            ->first();

        if ($category === null) {
            return collect();
        }

        $query = Tariff::query()
            ->where('tariff_category_id', $category->id)
            ->whereIn('care_class', array_map(static fn (InpatientCareClass $c): string => $c->value, InpatientCareClass::cases()));

        if ($careClass !== null) {
            $query->where('care_class', $careClass->value);
        }

        if ($onlyActive !== null) {
            $query->where('is_active', $onlyActive);
        }

        return $query->get()
            ->sortBy(static fn (Tariff $t): array => [
                $t->careClassEnum()?->sortOrder() ?? 99,
                $t->name,
            ])
            ->values();
    }

    public function listActiveRoomTariffs(): Collection
    {
        return $this->listAll(onlyActive: true)
            ->map(fn (Tariff $tariff): InpatientRoomTariffDto => $this->toDto($tariff))
            ->values();
    }

    public function findRoomTariff(string $tariffId): ?InpatientRoomTariffDto
    {
        $categoryId = TariffCategory::query()
            ->where('code', TariffCategory::CODE_ACCOMMODATION)
            ->value('id');

        if ($categoryId === null) {
            return null;
        }

        /** @var Tariff|null $tariff */
        $tariff = Tariff::query()
            ->where('tariff_category_id', $categoryId)
            ->whereKey($tariffId)
            ->first();

        if ($tariff === null || $tariff->careClassEnum() === null) {
            return null;
        }

        return $this->toDto($tariff);
    }

    public function findRoomTariffsByIds(array $tariffIds): array
    {
        $ids = array_values(array_unique(array_filter($tariffIds)));
        if ($ids === []) {
            return [];
        }

        $categoryId = TariffCategory::query()
            ->where('code', TariffCategory::CODE_ACCOMMODATION)
            ->value('id');

        if ($categoryId === null) {
            return [];
        }

        $tariffs = Tariff::query()
            ->where('tariff_category_id', $categoryId)
            ->whereIn('id', $ids)
            ->get();

        $map = [];
        foreach ($tariffs as $tariff) {
            if ($tariff->careClassEnum() !== null) {
                $map[$tariff->id] = $this->toDto($tariff);
            }
        }

        return $map;
    }

    /**
     * @throws ValidationException
     */
    public function assertValidRoomTariff(string $tariffId): InpatientRoomTariffDto
    {
        $dto = $this->findRoomTariff($tariffId);

        if ($dto === null) {
            throw ValidationException::withMessages([
                'room_tariff_id' => 'Tarif kamar rawat inap tidak ditemukan atau bukan kategori akomodasi rawat inap.',
            ]);
        }

        if (! $dto->isActive) {
            throw ValidationException::withMessages([
                'room_tariff_id' => 'Tarif kamar rawat inap yang dipilih sedang nonaktif.',
            ]);
        }

        return $dto;
    }

    public function create(SaveInpatientTariffDto $dto, ?string $actorUserId = null): Tariff
    {
        return DB::transaction(function () use ($dto, $actorUserId): Tariff {
            $category = $this->ensureAccommodationCategory();

            /** @var Tariff $tariff */
            $tariff = Tariff::query()->create([
                'tariff_category_id' => $category->id,
                'payer_plan_id' => null,
                'code' => strtoupper($dto->code),
                'care_class' => $dto->careClass->value,
                'name' => $dto->name,
                'amount' => round($dto->amount, 2),
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'is_active' => $dto->isActive,
            ]);

            $this->auditLogger->log(
                eventType: 'billing.inpatient_tariff.created',
                actorUserId: $actorUserId,
                metadata: [
                    'tariff_id' => $tariff->id,
                    'code' => $tariff->code,
                    'care_class' => $tariff->care_class,
                    'amount' => $tariff->amount,
                ],
            );

            return $tariff;
        });
    }

    public function update(Tariff $tariff, SaveInpatientTariffDto $dto, ?string $actorUserId = null): Tariff
    {
        return DB::transaction(function () use ($tariff, $dto, $actorUserId): Tariff {
            $previousAmount = $tariff->amount;
            $previousClass = $tariff->care_class;

            $tariff->forceFill([
                'code' => strtoupper($dto->code),
                'care_class' => $dto->careClass->value,
                'name' => $dto->name,
                'amount' => round($dto->amount, 2),
                'effective_from' => $dto->effectiveFrom,
                'effective_to' => $dto->effectiveTo,
                'is_active' => $dto->isActive,
            ])->save();

            $this->auditLogger->log(
                eventType: 'billing.inpatient_tariff.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'tariff_id' => $tariff->id,
                    'code' => $tariff->code,
                    'previous_care_class' => $previousClass,
                    'care_class' => $tariff->care_class,
                    'previous_amount' => $previousAmount,
                    'amount' => $tariff->amount,
                ],
            );

            return $tariff->refresh();
        });
    }

    public function toggleActive(Tariff $tariff, ?string $actorUserId = null): Tariff
    {
        return DB::transaction(function () use ($tariff, $actorUserId): Tariff {
            $tariff->forceFill([
                'is_active' => ! $tariff->is_active,
            ])->save();

            $this->auditLogger->log(
                eventType: 'billing.inpatient_tariff.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'tariff_id' => $tariff->id,
                    'code' => $tariff->code,
                    'is_active' => $tariff->is_active,
                ],
            );

            return $tariff->refresh();
        });
    }

    /**
     * Read-only count of rooms (`physical_type = 'ro'`) currently assigned to each tariff ID.
     *
     * @param  list<string>  $tariffIds
     * @return array<string, int>
     */
    public function roomCountsByTariffIds(array $tariffIds): array
    {
        $ids = array_values(array_unique(array_filter($tariffIds)));
        if ($ids === []) {
            return [];
        }

        $tenantId = TenantContext::id();
        if ($tenantId === null) {
            return [];
        }

        return DB::table(SchemaTable::name('master.locations'))
            ->selectRaw('room_tariff_id, COUNT(*) as total')
            ->where('tenant_id', $tenantId)
            ->where('physical_type', 'ro')
            ->whereIn('room_tariff_id', $ids)
            ->groupBy('room_tariff_id')
            ->pluck('total', 'room_tariff_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * Seed default inpatient room tariffs for all 7 official classes if not already present.
     *
     * @return Collection<int, Tariff>
     */
    public function seedDefaultClassTariffs(?string $actorUserId = null): Collection
    {
        return DB::transaction(function () use ($actorUserId): Collection {
            $category = $this->ensureAccommodationCategory();
            $created = collect();

            foreach (InpatientCareClass::ordered() as $class) {
                /** @var Tariff $tariff */
                $tariff = Tariff::query()->firstOrCreate(
                    ['code' => $class->defaultTariffCode()],
                    [
                        'tariff_category_id' => $category->id,
                        'payer_plan_id' => null,
                        'care_class' => $class->value,
                        'name' => $class->defaultTariffName(),
                        'amount' => $class->defaultDemoAmount(),
                        'is_active' => true,
                    ],
                );
                $created->push($tariff);
            }

            if ($actorUserId !== null) {
                $this->auditLogger->log(
                    eventType: 'billing.inpatient_tariff.seeded_defaults',
                    actorUserId: $actorUserId,
                    metadata: ['classes' => count(InpatientCareClass::ordered())],
                );
            }

            return $created;
        });
    }

    private function toDto(Tariff $tariff): InpatientRoomTariffDto
    {
        return new InpatientRoomTariffDto(
            id: $tariff->id,
            code: (string) ($tariff->code ?? ''),
            name: $tariff->name,
            careClass: $tariff->careClassEnum() ?? InpatientCareClass::KELAS_3,
            amount: (float) $tariff->amount,
            isActive: (bool) $tariff->is_active,
            effectiveFrom: $tariff->effective_from?->toDateString(),
            effectiveTo: $tariff->effective_to?->toDateString(),
        );
    }
}
