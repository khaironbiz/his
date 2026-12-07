<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schedules = SchemaTable::name('master.schedules');
        $slots = SchemaTable::name('master.schedule_slots');

        Schema::table($schedules, function (Blueprint $table): void {
            $table->unsignedSmallInteger('slot_duration_minutes')->default(15)->after('quota');
            $table->string('comment', 255)->nullable()->after('is_active');
            $table->string('fhir_id', 64)->nullable()->after('comment');
            $table->jsonb('fhir_payload')->nullable()->after('fhir_id');
        });

        Schema::table($slots, function (Blueprint $table): void {
            $table->string('block_reason', 255)->nullable()->after('status');
            $table->string('fhir_id', 64)->nullable()->after('block_reason');
            $table->jsonb('fhir_payload')->nullable()->after('fhir_id');

            $table->unique(['tenant_id', 'schedule_id', 'start_at'], 'uq_schedule_slots_tenant_start');
        });
    }

    public function down(): void
    {
        $schedules = SchemaTable::name('master.schedules');
        $slots = SchemaTable::name('master.schedule_slots');

        Schema::table($slots, function (Blueprint $table): void {
            $table->dropUnique('uq_schedule_slots_tenant_start');
            $table->dropColumn(['block_reason', 'fhir_id', 'fhir_payload']);
        });

        Schema::table($schedules, function (Blueprint $table): void {
            $table->dropColumn(['slot_duration_minutes', 'comment', 'fhir_id', 'fhir_payload']);
        });
    }
};
