<?php

declare(strict_types=1);

use App\Modules\IAM\Http\Controllers\Admin\PermissionManagementController;
use App\Modules\IAM\Http\Controllers\Admin\RoleManagementController;
use App\Modules\IAM\Http\Controllers\Admin\UserManagementController;
use App\Modules\IAM\Http\Controllers\Auth\LoginController;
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

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('auth.logout');
    Route::get('/auth/totp-setup', [TotpSetupController::class, 'show'])->name('auth.totp.setup');
    Route::post('/auth/totp-setup', [TotpSetupController::class, 'confirm'])->name('auth.totp.confirm');

    Route::prefix('admin/iam')
        ->middleware('role:admin')
        ->group(function (): void {
            Route::get('/users', [UserManagementController::class, 'index'])->name('admin.iam.users.index');
            Route::post('/users', [UserManagementController::class, 'store'])->name('admin.iam.users.store');
            Route::post('/users/{user}/reset-totp', [UserManagementController::class, 'resetTotp'])->name('admin.iam.users.reset-totp');
            Route::get('/roles', [RoleManagementController::class, 'index'])->name('admin.iam.roles.index');
            Route::put('/roles/{role}/permissions', [RoleManagementController::class, 'syncPermissions'])->name('admin.iam.roles.permissions.sync');
            Route::post('/permissions', [PermissionManagementController::class, 'store'])->name('admin.iam.permissions.store');
            Route::put('/permissions/{permission}', [PermissionManagementController::class, 'update'])->name('admin.iam.permissions.update');
        });
});
