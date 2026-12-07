<?php

declare(strict_types=1);

use App\Modules\IAM\Http\Controllers\Admin\PermissionManagementController;
use App\Modules\IAM\Http\Controllers\Admin\RoleManagementController;
use App\Modules\IAM\Http\Controllers\Admin\UserManagementController;
use App\Modules\IAM\Http\Controllers\Auth\ActiveRoleController;
use App\Modules\IAM\Http\Controllers\Auth\LoginController;
use App\Modules\IAM\Http\Controllers\Auth\TenantSwitchController;
use App\Modules\IAM\Http\Controllers\Auth\TotpSetupController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('auth.login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('auth.login.store');

    if (app()->isLocal()) {
        Route::post('/dev/quick-login', [LoginController::class, 'devQuickLogin'])
            ->name('auth.dev.quick-login');
    }
});

Route::get('/auth/tenant-handoff/{token}', [TenantSwitchController::class, 'handoff'])
    ->middleware('throttle:20,1')
    ->name('auth.tenant.handoff');

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('auth.logout');
    Route::post('/auth/active-role', [ActiveRoleController::class, 'switch'])->name('auth.active-role.switch');
    Route::post('/auth/switch-tenant', [TenantSwitchController::class, 'initiate'])->name('auth.tenant.switch');
    Route::get('/auth/totp-setup', [TotpSetupController::class, 'show'])->name('auth.totp.setup');
    Route::post('/auth/totp-setup', [TotpSetupController::class, 'confirm'])->name('auth.totp.confirm');

    Route::prefix('admin/iam')
        ->middleware('role:admin')
        ->group(function (): void {
            Route::get('/users', [UserManagementController::class, 'index'])->name('admin.iam.users.index');
            Route::post('/users', [UserManagementController::class, 'store'])->name('admin.iam.users.store');
            Route::get('/users/{user}', [UserManagementController::class, 'show'])->name('admin.iam.users.show');
            Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('admin.iam.users.update');
            Route::put('/users/{user}/roles', [UserManagementController::class, 'syncRoles'])->name('admin.iam.users.roles.sync');
            Route::patch('/users/{user}/toggle-status', [UserManagementController::class, 'toggleStatus'])->name('admin.iam.users.toggle-status');
            Route::post('/users/{user}/reset-pin', [UserManagementController::class, 'resetPin'])->name('admin.iam.users.reset-pin');
            Route::post('/users/{user}/unlock', [UserManagementController::class, 'unlock'])->name('admin.iam.users.unlock');
            Route::post('/users/{user}/reset-totp', [UserManagementController::class, 'resetTotp'])->name('admin.iam.users.reset-totp');
            Route::get('/roles', [RoleManagementController::class, 'index'])->name('admin.iam.roles.index');
            Route::put('/roles/{role}/permissions', [RoleManagementController::class, 'syncPermissions'])->name('admin.iam.roles.permissions.sync');
            Route::post('/permissions', [PermissionManagementController::class, 'store'])->name('admin.iam.permissions.store');
            Route::put('/permissions/{permission}', [PermissionManagementController::class, 'update'])->name('admin.iam.permissions.update');
        });
});
