<?php

declare(strict_types=1);

use App\Modules\Master\Http\Controllers\Admin\LocationController;
use App\Modules\Master\Http\Controllers\Admin\OrganizationController;
use Illuminate\Support\Facades\Route;

/**
 * HL7 FHIR R4 Organization & Location management routes — restricted to IAM Admin (`admin` role).
 */
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin/master')
    ->group(function (): void {
        Route::prefix('organizations')->group(function (): void {
            Route::get('/', [OrganizationController::class, 'index'])->name('admin.master.organizations.index');
            Route::post('/', [OrganizationController::class, 'store'])->name('admin.master.organizations.store');
            Route::get('/{organization}', [OrganizationController::class, 'show'])->name('admin.master.organizations.show');
            Route::put('/{organization}', [OrganizationController::class, 'update'])->name('admin.master.organizations.update');
            Route::get('/{organization}/fhir', [OrganizationController::class, 'fhirJson'])->name('admin.master.organizations.fhir');
        });

        Route::prefix('locations')->group(function (): void {
            Route::get('/', [LocationController::class, 'index'])->name('admin.master.locations.index');
            Route::post('/', [LocationController::class, 'store'])->name('admin.master.locations.store');
            Route::put('/{location}', [LocationController::class, 'update'])->name('admin.master.locations.update');
            Route::patch('/{location}/status', [LocationController::class, 'updateStatus'])->name('admin.master.locations.update-status');
            Route::get('/{location}/fhir', [LocationController::class, 'fhirJson'])->name('admin.master.locations.fhir');
        });
    });
