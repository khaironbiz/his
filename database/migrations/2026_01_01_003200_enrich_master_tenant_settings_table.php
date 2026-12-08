<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enrich `master.tenant_settings` with domain grouping, encryption flag, and actor attribution.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenantSettings = SchemaTable::name('master.tenant_settings');
        $users = SchemaTable::name('master.users');

        Schema::table($tenantSettings, function (Blueprint $table) use ($users): void {
            $table->string('group', 48)->default('general')->after('key');
            $table->boolean('is_encrypted')->default(false)->after('value');
            $table->foreignUuid('updated_by')->nullable()->after('is_encrypted')->constrained($users)->nullOnDelete();

            $table->index(['tenant_id', 'group'], 'idx_tenant_settings_tenant_group');
        });

        // Mark existing license rows as system-owned so they are protected from general settings edits.
        DB::table($tenantSettings)
            ->where('key', 'like', 'license.%')
            ->orWhere('key', 'like', 'system.%')
            ->update(['group' => 'system']);
    }

    public function down(): void
    {
        $tenantSettings = SchemaTable::name('master.tenant_settings');

        Schema::table($tenantSettings, function (Blueprint $table): void {
            $table->dropIndex('idx_tenant_settings_tenant_group');
            $table->dropForeign(['updated_by']);
            $table->dropColumn(['group', 'is_encrypted', 'updated_by']);
        });
    }
};
