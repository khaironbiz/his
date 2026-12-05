<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billingService,
    ) {}

    public function index(): View
    {
        return view('billing::kasir.invoices.index', [
            'invoices' => Invoice::query()->latest()->paginate(20),
        ]);
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:cash,qris,edc,transfer,deposit'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ]);

        $this->billingService->payInvoice($invoice, $validated['payment_method'], (float) $validated['amount']);

        return redirect()->route('kasir.billing.invoices.index')->with('status', 'Pembayaran berhasil dicatat.');
    }
}
