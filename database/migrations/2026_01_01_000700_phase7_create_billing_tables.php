<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 7: Schema `billing` (12 tenant-scoped tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $payers = SchemaTable::name('master.payers');
        $payerPlans = SchemaTable::name('master.payer_plans');
        $patients = SchemaTable::name('clinical.patients');
        $encounters = SchemaTable::name('clinical.encounters');

        $cats = SchemaTable::name('billing.tariff_categories');
        $tariffs = SchemaTable::name('billing.tariffs');
        $tariffComps = SchemaTable::name('billing.tariff_components');
        $charges = SchemaTable::name('billing.charge_items');
        $invoices = SchemaTable::name('billing.invoices');
        $invItems = SchemaTable::name('billing.invoice_items');
        $shifts = SchemaTable::name('billing.cashier_shifts');
        $payments = SchemaTable::name('billing.payments');
        $allocs = SchemaTable::name('billing.payment_allocations');
        $deposits = SchemaTable::name('billing.patient_deposits');
        $claims = SchemaTable::name('billing.insurance_claims');
        $claimItems = SchemaTable::name('billing.insurance_claim_items');

        Schema::create($cats, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['tenant_id', 'code'], 'uq_tariff_categories_code');
        });

        Schema::create($tariffs, function (Blueprint $table) use ($tenants, $cats, $payerPlans): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('tariff_category_id')->constrained($cats)->restrictOnDelete();
            $table->foreignUuid('payer_plan_id')->nullable()->constrained($payerPlans)->nullOnDelete();
            $table->string('care_class', 32)->default('standard');
            $table->string('name', 180);
            $table->decimal('amount', 18, 2)->default(0);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'tariff_category_id'], 'idx_tariffs_tenant_cat');
        });

        Schema::create($tariffComps, function (Blueprint $table) use ($tenants, $tariffs): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('tariff_id')->constrained($tariffs)->cascadeOnDelete();
            $table->string('component_type', 48); // jasa_sarana|jasa_pelayanan|bhp
            $table->decimal('amount', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create($charges, function (Blueprint $table) use ($tenants, $encounters, $tariffs): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('tariff_id')->nullable()->constrained($tariffs)->nullOnDelete();
            $table->string('source_module', 48);
            $table->uuid('source_id');
            $table->string('description', 220)->nullable();
            $table->decimal('qty', 14, 4)->default(1);
            $table->decimal('unit_price', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->boolean('is_billed')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id', 'is_billed'], 'idx_charge_items_enc');
        });

        Schema::create($invoices, function (Blueprint $table) use ($tenants, $encounters, $patients, $payers): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->foreignUuid('payer_id')->nullable()->constrained($payers)->nullOnDelete();
            $table->string('invoice_number', 64);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('tax', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->string('status', 24)->default('unpaid'); // unpaid|partial|paid|void
            $table->timestamps();
            $table->unique(['tenant_id', 'invoice_number'], 'uq_invoices_tenant_num');
        });

        Schema::create($invItems, function (Blueprint $table) use ($tenants, $invoices, $charges): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained($invoices)->cascadeOnDelete();
            $table->foreignUuid('charge_item_id')->constrained($charges)->restrictOnDelete();
            $table->decimal('qty', 14, 4);
            $table->decimal('amount', 18, 2);
            $table->timestamps();
        });

        Schema::create($shifts, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('cashier_user_id');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_balance', 18, 2)->default(0);
            $table->jsonb('totals_by_method')->nullable();
            $table->string('status', 24)->default('open');
            $table->timestamps();
        });

        Schema::create($payments, function (Blueprint $table) use ($tenants, $shifts): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('cashier_shift_id')->nullable()->constrained($shifts)->nullOnDelete();
            $table->string('payment_method', 32); // cash|qris|edc|transfer|deposit
            $table->decimal('amount', 18, 2);
            $table->timestamp('paid_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create($allocs, function (Blueprint $table) use ($tenants, $payments, $invoices): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('payment_id')->constrained($payments)->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained($invoices)->cascadeOnDelete();
            $table->decimal('allocated_amount', 18, 2);
            $table->timestamps();
        });

        Schema::create($deposits, function (Blueprint $table) use ($tenants, $patients, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->nullable()->constrained($encounters)->nullOnDelete();
            $table->decimal('amount', 18, 2);
            $table->decimal('balance', 18, 2);
            $table->string('type', 24)->default('in'); // in|used|refund
            $table->timestamps();
        });

        Schema::create($claims, function (Blueprint $table) use ($tenants, $encounters, $payers): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('payer_id')->constrained($payers)->restrictOnDelete();
            $table->string('claim_number', 64);
            $table->string('sep_number', 64)->nullable();
            $table->string('inacbg_code', 32)->nullable();
            $table->decimal('submitted_amount', 18, 2)->default(0);
            $table->decimal('approved_amount', 18, 2)->default(0);
            $table->string('verification_status', 24)->default('draft');
            $table->timestamps();
            $table->unique(['tenant_id', 'claim_number'], 'uq_insurance_claims_num');
        });

        Schema::create($claimItems, function (Blueprint $table) use ($tenants, $claims, $invItems): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('insurance_claim_id')->constrained($claims)->cascadeOnDelete();
            $table->foreignUuid('invoice_item_id')->constrained($invItems)->restrictOnDelete();
            $table->decimal('claimed_amount', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'billing.insurance_claim_items', 'billing.insurance_claims', 'billing.patient_deposits',
            'billing.payment_allocations', 'billing.payments', 'billing.cashier_shifts',
            'billing.invoice_items', 'billing.invoices', 'billing.charge_items',
            'billing.tariff_components', 'billing.tariffs', 'billing.tariff_categories',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
