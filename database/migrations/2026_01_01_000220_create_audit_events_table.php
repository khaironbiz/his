<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only security & access audit table (`audit.audit_events`).
 * Tracks authentication events (login, failed attempts, lockout, TOTP reset)
 * and sensitive clinical record access (UU PDP compliance).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');

        Schema::create(SchemaTable::name('audit.audit_events'), function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('actor_user_id')->nullable();
            $table->uuid('patient_id')->nullable();
            $table->string('event_type', 64);
            $table->string('ip_address', 45)->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['tenant_id', 'event_type', 'occurred_at'], 'idx_audit_events_tenant_type');
            $table->index(['tenant_id', 'actor_user_id'], 'idx_audit_events_actor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SchemaTable::name('audit.audit_events'));
    }
};
