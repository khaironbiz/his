<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates `master.organization_managers` for structural organization manager/PIC assignments
 * and scoped delegated management capabilities with PostgreSQL Multi-Tenant RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tableName = SchemaTable::name('master.organization_managers');
        $tenants = SchemaTable::name('master.tenants');
        $organizations = SchemaTable::name('master.organizations');
        $users = SchemaTable::name('master.users');

        Schema::create($tableName, function (Blueprint $table) use ($tenants, $organizations, $users): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained($organizations)->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained($users)->cascadeOnDelete();
            $table->string('role_title', 40); // head_of_installation|head_of_unit|head_of_room|deputy_manager|unit_admin|pic
            $table->string('custom_title', 120)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_manage_sub_orgs')->default(true);
            $table->boolean('can_manage_locations')->default(true);
            $table->boolean('can_manage_schedules')->default(true);
            $table->boolean('can_manage_staff')->default(true);
            $table->boolean('can_approve_pr')->default(false);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->foreignUuid('assigned_by')->nullable()->constrained($users)->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'organization_id', 'user_id', 'role_title'],
                'uq_org_managers_tenant_org_user_role'
            );
            $table->index(['tenant_id', 'organization_id', 'is_active'], 'idx_org_managers_tenant_org_active');
            $table->index(['tenant_id', 'user_id', 'is_active'], 'idx_org_managers_tenant_user_active');
        });

        if (SchemaTable::isPostgres()) {
            DB::unprepared(<<<'SQL'
                ALTER TABLE master.organization_managers ENABLE ROW LEVEL SECURITY;
                ALTER TABLE master.organization_managers FORCE ROW LEVEL SECURITY;
                DROP POLICY IF EXISTS tenant_isolation_policy ON master.organization_managers;
                CREATE POLICY tenant_isolation_policy ON master.organization_managers
                    USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID)
                    WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID);
            SQL);
        }
    }

    public function down(): void
    {
        $tableName = SchemaTable::name('master.organization_managers');

        if (SchemaTable::isPostgres()) {
            DB::unprepared('DROP POLICY IF EXISTS tenant_isolation_policy ON master.organization_managers;');
        }

        Schema::dropIfExists($tableName);
    }
};
