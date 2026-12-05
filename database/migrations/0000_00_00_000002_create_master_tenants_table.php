<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 0 (2/2): Create global `master.tenants` table (excluded from RLS).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create(SchemaTable::name('master.tenants'), function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('name', 180);
            $table->string('subdomain', 64)->unique();
            $table->string('db_status', 24)->default('active');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('satusehat_org_id', 64)->nullable();
            $table->string('bpjs_ppk_code', 32)->nullable();
            $table->jsonb('settings')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SchemaTable::name('master.tenants'));
    }
};
