<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Introduces Global Identity + Tenant Membership for multi-hospital staff (e.g. doctors
 * practicing across multiple hospital tenants) while preserving strict PostgreSQL RLS
 * isolation on `master.users` and all 99+ tenant-scoped tables.
 *
 * - `master.global_identities` (Global, NO RLS): stores single-identity login credentials
 *   (email, optional SATUSEHAT IHS practitioner ID, PIN hash, encrypted TOTP secret).
 * - `master.global_identity_tenants` (Global, NO RLS, Zero-PII): O(1) UUID membership
 *   index mapping `global_identity_id <-> (tenant_id, user_id, is_active)` for Tenant Switcher
 *   without bypassing RLS on `master.users`.
 * - `master.users.global_identity_id`: nullable FK linking a tenant-scoped user account to
 *   its global identity (`UNIQUE (tenant_id, global_identity_id)`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $globalIdentities = SchemaTable::name('master.global_identities');
        $globalIdentityTenants = SchemaTable::name('master.global_identity_tenants');
        $tenants = SchemaTable::name('master.tenants');
        $users = SchemaTable::name('master.users');

        Schema::create($globalIdentities, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email', 255)->unique('uq_global_identities_email');
            $table->string('full_name', 255);
            $table->string('ihs_practitioner_id', 100)->nullable()->unique('uq_global_identities_ihs_practitioner');
            $table->string('pin_hash', 255);
            $table->text('totp_secret_encrypted')->nullable();
            $table->timestamp('totp_confirmed_at')->nullable();
            $table->text('recovery_codes_encrypted')->nullable();
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table($users, function (Blueprint $table) use ($globalIdentities): void {
            $table->uuid('global_identity_id')->nullable()->after('tenant_id');
            $table->foreign('global_identity_id', 'fk_users_global_identity')
                ->references('id')
                ->on($globalIdentities)
                ->nullOnDelete();
            $table->unique(['tenant_id', 'global_identity_id'], 'uq_users_tenant_global_identity');
            $table->index('global_identity_id', 'idx_users_global_identity');
        });

        Schema::create($globalIdentityTenants, function (Blueprint $table) use ($globalIdentities, $tenants, $users): void {
            $table->uuid('id')->primary();
            $table->uuid('global_identity_id');
            $table->uuid('tenant_id');
            $table->uuid('user_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('global_identity_id', 'fk_git_global_identity')
                ->references('id')
                ->on($globalIdentities)
                ->cascadeOnDelete();
            $table->foreign('tenant_id', 'fk_git_tenant')
                ->references('id')
                ->on($tenants)
                ->cascadeOnDelete();
            $table->foreign('user_id', 'fk_git_user')
                ->references('id')
                ->on($users)
                ->cascadeOnDelete();

            $table->unique(['global_identity_id', 'tenant_id'], 'uq_git_identity_tenant');
            $table->unique('user_id', 'uq_git_user');
            $table->index(['global_identity_id', 'is_active'], 'idx_git_identity_active');
        });
    }

    public function down(): void
    {
        $globalIdentities = SchemaTable::name('master.global_identities');
        $globalIdentityTenants = SchemaTable::name('master.global_identity_tenants');
        $users = SchemaTable::name('master.users');

        Schema::dropIfExists($globalIdentityTenants);

        Schema::table($users, function (Blueprint $table): void {
            $table->dropForeign('fk_users_global_identity');
            $table->dropUnique('uq_users_tenant_global_identity');
            $table->dropIndex('idx_users_global_identity');
            $table->dropColumn('global_identity_id');
        });

        Schema::dropIfExists($globalIdentities);
    }
};
