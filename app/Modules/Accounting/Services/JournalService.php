<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Atomic Double-Entry Journal posting service.
 * Enforces `SUM(debit) == SUM(credit) > 0` and open fiscal period rules
 * (reinforced at DB commit by PostgreSQL Deferred Constraint Trigger).
 */
final class JournalService
{
    /**
     * @param  array<int, array{account_id: string, cost_center_id?: ?string, debit?: float|int, credit?: float|int, description?: ?string}>  $lines
     *
     * @throws ValidationException
     */
    public function post(
        string $entryDate,
        string $description,
        array $lines,
        ?string $sourceModule = null,
        ?string $sourceId = null,
    ): JournalEntry {
        $totalDebit = round(array_sum(array_map(static fn (array $l): float => (float) ($l['debit'] ?? 0), $lines)), 2);
        $totalCredit = round(array_sum(array_map(static fn (array $l): float => (float) ($l['credit'] ?? 0), $lines)), 2);

        if ($totalDebit <= 0 || abs($totalDebit - $totalCredit) > 0.001) {
            throw ValidationException::withMessages([
                'lines' => sprintf('Jurnal tidak seimbang: debit=%.2f, credit=%.2f.', $totalDebit, $totalCredit),
            ]);
        }

        $period = FiscalPeriod::query()
            ->whereDate('start_date', '<=', $entryDate)
            ->whereDate('end_date', '>=', $entryDate)
            ->first();

        if ($period !== null && $period->status === 'hard_closed') {
            throw ValidationException::withMessages([
                'entry_date' => 'Periode fiskal sudah hard-closed dan tidak menerima mutasi jurnal.',
            ]);
        }

        return DB::transaction(function () use ($entryDate, $description, $lines, $sourceModule, $sourceId, $period): JournalEntry {
            /** @var JournalEntry $entry */
            $entry = JournalEntry::query()->create([
                'fiscal_period_id' => $period?->id,
                'journal_number' => 'JRN-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'entry_date' => $entryDate,
                'source_module' => $sourceModule,
                'source_id' => $sourceId,
                'description' => $description,
                'status' => 'posted',
            ]);

            foreach ($lines as $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'account_id' => $line['account_id'],
                    'cost_center_id' => $line['cost_center_id'] ?? null,
                    'debit' => round((float) ($line['debit'] ?? 0), 2),
                    'credit' => round((float) ($line['credit'] ?? 0), 2),
                    'description' => $line['description'] ?? $description,
                ]);
            }

            return $entry->load('lines.account');
        });
    }
}
