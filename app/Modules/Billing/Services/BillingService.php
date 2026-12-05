<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\ChargeItem;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Modules\Billing\Models\Payment;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BillingService
{
    /**
     * Generate an invoice from all unbilled charge items of an encounter.
     *
     * @throws ValidationException
     */
    public function createInvoiceForEncounter(string $encounterId, string $patientId, float $discount = 0.0, float $tax = 0.0): Invoice
    {
        return DB::transaction(function () use ($encounterId, $patientId, $discount, $tax): Invoice {
            $charges = ChargeItem::query()
                ->where('encounter_id', $encounterId)
                ->where('is_billed', false)
                ->get();

            if ($charges->isEmpty()) {
                throw ValidationException::withMessages([
                    'encounter_id' => 'Tidak ada item tagihan yang belum difakturkan.',
                ]);
            }

            $subtotal = round((float) $charges->sum('total_amount'), 2);
            $total = max(0.0, round($subtotal - $discount + $tax, 2));

            /** @var Invoice $invoice */
            $invoice = Invoice::query()->create([
                'encounter_id' => $encounterId,
                'patient_id' => $patientId,
                'invoice_number' => 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $total,
                'paid_amount' => 0,
                'status' => 'unpaid',
            ]);

            foreach ($charges as $charge) {
                InvoiceItem::query()->create([
                    'invoice_id' => $invoice->id,
                    'charge_item_id' => $charge->id,
                    'qty' => $charge->qty,
                    'amount' => $charge->total_amount,
                ]);
                $charge->forceFill(['is_billed' => true])->save();
            }

            return $invoice->load('items');
        });
    }

    /**
     * Record a cashier payment and allocate it to an invoice (supports split billing).
     */
    public function payInvoice(Invoice $invoice, string $method, float $amount): Payment
    {
        return DB::transaction(function () use ($invoice, $method, $amount): Payment {
            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'payment_method' => $method,
                'amount' => $amount,
                'paid_at' => now(),
            ]);

            DB::table(SchemaTable::name('billing.payment_allocations'))->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => TenantContext::id(),
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'allocated_amount' => $amount,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $newPaid = round($invoice->paid_amount + $amount, 2);
            $status = $newPaid >= $invoice->total ? 'paid' : 'partial';

            $invoice->forceFill([
                'paid_amount' => $newPaid,
                'status' => $status,
            ])->save();

            return $payment;
        });
    }
}
