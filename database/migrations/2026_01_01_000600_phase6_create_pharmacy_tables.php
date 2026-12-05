<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6: Schema `pharmacy` (14 tenant-scoped medication safety tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $encounters = SchemaTable::name('clinical.encounters');
        $invItems = SchemaTable::name('procurement.inventory_items');
        $warehouses = SchemaTable::name('procurement.warehouses');
        $batches = SchemaTable::name('procurement.stock_batches');

        $meds = SchemaTable::name('pharmacy.medications');
        $medReqs = SchemaTable::name('pharmacy.medication_requests');
        $medReqItems = SchemaTable::name('pharmacy.medication_request_items');
        $medReqIngs = SchemaTable::name('pharmacy.medication_request_ingredients');
        $reviews = SchemaTable::name('pharmacy.prescription_reviews');
        $clarifications = SchemaTable::name('pharmacy.prescription_clarifications');
        $dispenses = SchemaTable::name('pharmacy.medication_dispenses');
        $dispenseItems = SchemaTable::name('pharmacy.medication_dispense_items');
        $admins = SchemaTable::name('pharmacy.medication_administrations');
        $returns = SchemaTable::name('pharmacy.medication_returns');
        $returnItems = SchemaTable::name('pharmacy.medication_return_items');
        $interactions = SchemaTable::name('pharmacy.drug_interactions');
        $formulary = SchemaTable::name('pharmacy.formulary_items');
        $counseling = SchemaTable::name('pharmacy.counseling_records');

        Schema::create($meds, function (Blueprint $table) use ($tenants, $invItems): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->nullable()->constrained($invItems)->nullOnDelete();
            $table->string('name', 200);
            $table->string('substance_code', 64)->nullable();
            $table->string('kfa_code', 64)->nullable();
            $table->string('snomed_code', 64)->nullable();
            $table->string('atc_code', 32)->nullable();
            $table->boolean('is_high_alert')->default(false);
            $table->boolean('is_lasa')->default(false);
            $table->boolean('is_narcotic')->default(false);
            $table->boolean('is_psychotropic')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'substance_code'], 'idx_medications_substance');
        });

        Schema::create($medReqs, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->uuid('prescriber_id');
            $table->string('prescription_number', 64);
            $table->string('status', 24)->default('active'); // active|reviewed|dispensed|stopped|cancelled
            $table->string('priority', 24)->default('routine'); // routine|urgent|stat
            $table->timestamps();
            $table->unique(['tenant_id', 'prescription_number'], 'uq_med_requests_tenant_num');
        });

        Schema::create($medReqItems, function (Blueprint $table) use ($tenants, $medReqs, $meds): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_request_id')->constrained($medReqs)->cascadeOnDelete();
            $table->foreignUuid('medication_id')->nullable()->constrained($meds)->nullOnDelete();
            $table->string('compound_name', 180)->nullable();
            $table->boolean('is_compound')->default(false);
            $table->decimal('qty', 14, 4)->default(1);
            $table->string('dose', 64)->nullable();
            $table->string('route', 48)->nullable();
            $table->string('frequency', 64)->nullable();
            $table->string('duration', 48)->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_high_alert')->default(false);
            $table->uuid('stopped_by')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->text('stop_reason')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'medication_request_id'], 'idx_med_req_items_req');
        });

        Schema::create($medReqIngs, function (Blueprint $table) use ($tenants, $medReqItems, $meds): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_request_item_id')->constrained($medReqItems)->cascadeOnDelete();
            $table->foreignUuid('medication_id')->constrained($meds)->restrictOnDelete();
            $table->decimal('qty', 14, 4);
            $table->string('uom', 32)->default('mg');
            $table->timestamps();
        });

        Schema::create($reviews, function (Blueprint $table) use ($tenants, $medReqItems): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_request_item_id')->constrained($medReqItems)->cascadeOnDelete();
            $table->uuid('reviewer_id');
            $table->boolean('admin_ok')->default(false);
            $table->boolean('pharmaceutical_ok')->default(false);
            $table->boolean('clinical_ok')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create($clarifications, function (Blueprint $table) use ($tenants, $medReqItems): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_request_item_id')->constrained($medReqItems)->cascadeOnDelete();
            $table->uuid('pharmacist_id');
            $table->uuid('doctor_id')->nullable();
            $table->text('proposed_change');
            $table->string('status', 24)->default('pending'); // pending|approved|rejected
            $table->text('doctor_response')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create($dispenses, function (Blueprint $table) use ($tenants, $medReqs, $warehouses): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_request_id')->constrained($medReqs)->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')->nullable()->constrained($warehouses)->nullOnDelete();
            $table->uuid('dispensed_by');
            $table->uuid('double_check_by')->nullable();
            $table->timestamp('double_check_at')->nullable();
            $table->timestamp('dispensed_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create($dispenseItems, function (Blueprint $table) use ($tenants, $dispenses, $medReqItems, $batches): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_dispense_id')->constrained($dispenses)->cascadeOnDelete();
            $table->foreignUuid('medication_request_item_id')->constrained($medReqItems)->cascadeOnDelete();
            $table->foreignUuid('stock_batch_id')->nullable()->constrained($batches)->nullOnDelete();
            $table->decimal('qty', 14, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->timestamps();
        });

        Schema::create($admins, function (Blueprint $table) use ($tenants, $encounters, $medReqItems): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('medication_request_item_id')->constrained($medReqItems)->cascadeOnDelete();
            $table->uuid('nurse_id');
            $table->uuid('double_check_by')->nullable();
            $table->boolean('six_rights_verified')->default(true);
            $table->timestamp('administered_at');
            $table->timestamps();
        });

        Schema::create($returns, function (Blueprint $table) use ($tenants, $encounters, $dispenses): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('medication_dispense_id')->constrained($dispenses)->cascadeOnDelete();
            $table->uuid('returned_by');
            $table->uuid('received_by')->nullable();
            $table->string('status', 24)->default('submitted');
            $table->timestamps();
        });

        Schema::create($returnItems, function (Blueprint $table) use ($tenants, $returns, $batches): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_return_id')->constrained($returns)->cascadeOnDelete();
            $table->foreignUuid('stock_batch_id')->nullable()->constrained($batches)->nullOnDelete();
            $table->decimal('qty', 14, 4);
            $table->timestamps();
        });

        Schema::create($interactions, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('substance_a_code', 64);
            $table->string('substance_b_code', 64);
            $table->string('severity', 24)->default('major');
            $table->text('description');
            $table->timestamps();
        });

        Schema::create($formulary, function (Blueprint $table) use ($tenants, $meds): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_id')->constrained($meds)->cascadeOnDelete();
            $table->string('formulary_type', 24)->default('RS'); // RS|FORNAS
            $table->text('restrictions')->nullable();
            $table->timestamps();
        });

        Schema::create($counseling, function (Blueprint $table) use ($tenants, $encounters, $dispenses): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('medication_dispense_id')->nullable()->constrained($dispenses)->nullOnDelete();
            $table->uuid('pharmacist_id');
            $table->text('notes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'pharmacy.counseling_records', 'pharmacy.formulary_items', 'pharmacy.drug_interactions',
            'pharmacy.medication_return_items', 'pharmacy.medication_returns', 'pharmacy.medication_administrations',
            'pharmacy.medication_dispense_items', 'pharmacy.medication_dispenses', 'pharmacy.prescription_clarifications',
            'pharmacy.prescription_reviews', 'pharmacy.medication_request_ingredients', 'pharmacy.medication_request_items',
            'pharmacy.medication_requests', 'pharmacy.medications',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
