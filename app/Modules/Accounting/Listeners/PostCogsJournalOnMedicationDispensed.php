<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Listeners;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\CostCenter;
use App\Modules\Accounting\Services\JournalService;
use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;

/**
 * Auto-COGS Journal listener: posts Dr HPP Farmasi (5101) / Cr Persediaan Obat (1301)
 * inside the same ACID transaction when Pharmacy dispatches MedicationDispensed.
 */
final class PostCogsJournalOnMedicationDispensed
{
    public function __construct(
        private readonly JournalService $journalService,
    ) {}

    public function handle(MedicationDispensed $event): void
    {
        if ($event->totalCogs <= 0) {
            return;
        }

        $cogsAccount = ChartOfAccount::query()->where('account_code', '5101')->first();
        $inventoryAccount = ChartOfAccount::query()->where('account_code', '1301')->first();

        if ($cogsAccount === null || $inventoryAccount === null) {
            return;
        }

        $pharmacyCostCenter = CostCenter::query()->where('code', 'FARM')->first();

        $this->journalService->post(
            entryDate: now()->toDateString(),
            description: 'Auto-COGS Farmasi Dispense',
            lines: [
                [
                    'account_id' => $cogsAccount->id,
                    'cost_center_id' => $pharmacyCostCenter?->id,
                    'debit' => $event->totalCogs,
                    'credit' => 0,
                    'description' => 'HPP Obat Keluar (FEFO)',
                ],
                [
                    'account_id' => $inventoryAccount->id,
                    'cost_center_id' => $pharmacyCostCenter?->id,
                    'debit' => 0,
                    'credit' => $event->totalCogs,
                    'description' => 'Pengurangan Persediaan Obat (FEFO)',
                ],
            ],
            sourceModule: 'pharmacy',
            sourceId: $event->dispenseId,
        );
    }
}
