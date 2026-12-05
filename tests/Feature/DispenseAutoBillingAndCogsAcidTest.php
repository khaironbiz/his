<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\CostCenter;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Billing\Models\ChargeItem;
use App\Modules\Billing\Services\BillingService;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Services\PharmacyWorkflowService;
use App\Modules\Pharmacy\Services\PrescriptionService;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\TenantContext;

it('executes dispense -> FEFO -> auto-billing -> COGS journal atomically and supports split invoice payment', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-ACID', 'name' => 'RS ACID', 'subdomain' => 'acid', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.acid');
    $pharmacist = setupClinicalActor($tenant, 'apoteker', 'apt.acid');

    TenantContext::run($tenant->id, function () use ($doctor, $pharmacist): void {
        ChartOfAccount::query()->create(['account_code' => '5101', 'account_name' => 'HPP Farmasi', 'account_type' => 'COGS', 'normal_balance' => 'DEBIT']);
        ChartOfAccount::query()->create(['account_code' => '1301', 'account_name' => 'Persediaan Obat', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT']);
        CostCenter::query()->create(['code' => 'FARM', 'name' => 'Instalasi Farmasi']);

        $wh = Warehouse::query()->create(['code' => 'DEPO-1', 'name' => 'Depo Utama']);
        $invItem = InventoryItem::query()->create(['sku' => 'SKU-PCM', 'name' => 'Paracetamol 500mg', 'base_uom' => 'tab']);
        StockBatch::query()->create([
            'warehouse_id' => $wh->id, 'inventory_item_id' => $invItem->id,
            'batch_number' => 'LOT-A', 'expired_date' => now()->addMonths(6)->toDateString(),
            'qty_on_hand' => 50, 'unit_cost' => 1000,
        ]);

        $med = Medication::query()->create([
            'inventory_item_id' => $invItem->id, 'name' => 'Paracetamol 500mg',
            'substance_code' => 'PARACETAMOL', 'is_high_alert' => false,
        ]);

        $patient = Patient::query()->create(['mrn' => 'RM-ACID-1', 'full_name' => 'Pasien ACID', 'gender' => 'male']);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-ACID-1', 'class' => 'RJ']);

        $rx = app(PrescriptionService::class)->createPrescription(
            encounterId: $encounter->id,
            patientId: $patient->id,
            prescriberId: $doctor->id,
            items: [['medication_id' => $med->id, 'qty' => 10]],
        );

        app(PharmacyWorkflowService::class)->dispense(
            request: $rx,
            dispensedById: $pharmacist->id,
            warehouseId: $wh->id,
        );

        // 1. Auto-Billing charge item created (10 * 1000 * 1.25 markup = 12,500)
        $charge = ChargeItem::query()->where('encounter_id', $encounter->id)->first();
        expect($charge)->not->toBeNull()
            ->and($charge->total_amount)->toBe(12500.0);

        // 2. Auto-COGS Journal posted (Dr 5101 = 10,000 / Cr 1301 = 10,000)
        $journal = JournalEntry::query()->with('lines')->where('source_module', 'pharmacy')->first();
        expect($journal)->not->toBeNull()
            ->and($journal->lines)->toHaveCount(2)
            ->and((float) $journal->lines->sum('debit'))->toBe(10000.0)
            ->and((float) $journal->lines->sum('credit'))->toBe(10000.0);

        // 3. Generate Invoice & Split Payment (5,000 cash + 7,500 qris -> paid)
        $billing = app(BillingService::class);
        $invoice = $billing->createInvoiceForEncounter($encounter->id, $patient->id);
        expect($invoice->total)->toBe(12500.0)->and($invoice->status)->toBe('unpaid');

        $billing->payInvoice($invoice, 'cash', 5000.0);
        expect($invoice->fresh()->status)->toBe('partial');

        $billing->payInvoice($invoice->fresh(), 'qris', 7500.0);
        expect($invoice->fresh()->status)->toBe('paid');
    });
});
