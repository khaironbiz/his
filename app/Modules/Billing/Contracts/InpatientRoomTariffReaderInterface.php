<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Domain\DTOs\InpatientRoomTariffDto;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

interface InpatientRoomTariffReaderInterface
{
    /**
     * List all active inpatient room accommodation tariffs for the current tenant,
     * ordered by InpatientCareClass hierarchy and name.
     *
     * @return Collection<int, InpatientRoomTariffDto>
     */
    public function listActiveRoomTariffs(): Collection;

    public function findRoomTariff(string $tariffId): ?InpatientRoomTariffDto;

    /**
     * Batch-load inpatient room tariffs keyed by tariff UUID.
     *
     * @param  list<string>  $tariffIds
     * @return array<string, InpatientRoomTariffDto>
     */
    public function findRoomTariffsByIds(array $tariffIds): array;

    /**
     * Assert that the given tariff ID exists in the current tenant, belongs to the
     * inpatient accommodation category, has a valid InpatientCareClass, and is active.
     *
     * @throws ValidationException
     */
    public function assertValidRoomTariff(string $tariffId): InpatientRoomTariffDto;
}
