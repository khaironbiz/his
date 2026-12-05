<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 (1/2): Tenant-scoped IAM & RBAC Tables.
 * - master.roles
 * - master.role_permissions
 * - master.users (Auth: username + PIN + Google Authenticator TOTP)
 * - master.user_roles
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenantsTable = SchemaTable::name('master.tenants');
        $permissionsTable = SchemaTable::name('master.permissions');
        $rolesTable = SchemaTable::name('master.roles');
        $rolePermissionsTable = SchemaTable::name('master.role_permissions');
        $usersTable = SchemaTable::name('master.users');
        $userRolesTable = SchemaTable::name('master.user_roles');

        Schema::create($rolesTable, function (Blueprint $table) use ($tenantsTable): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenantsTable)->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_roles_tenant_code');
            $table->index(['tenant_id', 'name'], 'idx_roles_tenant_name');
        });

        Schema::create($rolePermissionsTable, function (Blueprint $table) use ($tenantsTable, $rolesTable, $permissionsTable): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenantsTable)->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained($rolesTable)->cascadeOnDelete();
            $table->foreignUuid('permission_id')->constrained($permissionsTable)->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'role_id', 'permission_id'], 'uq_role_permissions_tenant');
            $table->index(['tenant_id', 'role_id'], 'idx_role_permissions_role');
        });

        Schema::create($usersTable, function (Blueprint $table) use ($tenantsTable): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenantsTable)->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('email', 180);
            $table->string('username', 64);
            $table->string('pin_hash');
            $table->text('totp_secret_encrypted')->nullable();
            $table->timestamp('totp_confirmed_at')->nullable();
            $table->text('recovery_codes_encrypted')->nullable();
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();

            $table->unique(['tenant_id', 'email'], 'uq_users_tenant_email');
            $table->unique(['tenant_id', 'username'], 'uq_users_tenant_username');
            $table->index(['tenant_id', 'is_active'], 'idx_users_tenant_active');
        });

        Schema::create($userRolesTable, function (Blueprint $table) use ($tenantsTable, $usersTable, $rolesTable): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenantsTable)->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained($usersTable)->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained($rolesTable)->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id', 'role_id'], 'uq_user_roles_tenant');
            $table->index(['tenant_id', 'user_id'], 'idx_user_roles_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SchemaTable::name('master.user_roles'));
        Schema::dropIfExists(SchemaTable::name('master.users'));
        Schema::dropIfExists(SchemaTable::name('master.role_permissions'));
        Schema::dropIfExists(SchemaTable::name('master.roles'));
    }
};
