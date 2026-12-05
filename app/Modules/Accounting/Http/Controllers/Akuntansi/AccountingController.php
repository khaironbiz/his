<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Http\Controllers\Akuntansi;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\JournalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AccountingController extends Controller
{
    public function __construct(
        private readonly FinancialReportService $reportService,
        private readonly JournalService $journalService,
    ) {}

    public function reports(Request $request): View
    {
        $startDate = (string) $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate = (string) $request->query('end_date', now()->endOfMonth()->toDateString());

        return view('accounting::akuntansi.reports.index', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'trialBalance' => $this->reportService->trialBalance($startDate, $endDate),
            'profitAndLoss' => $this->reportService->profitAndLoss($startDate, $endDate),
        ]);
    }

    public function storeJournal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'uuid'],
            'lines.*.cost_center_id' => ['nullable', 'uuid'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $this->journalService->post(
            entryDate: $validated['entry_date'],
            description: $validated['description'],
            lines: $validated['lines'],
            sourceModule: 'accounting',
        );

        return redirect()->route('akuntansi.accounting.reports.index')->with('status', 'Jurnal umum berhasil diposting.');
    }
}
