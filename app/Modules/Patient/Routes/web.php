<?php

declare(strict_types=1);

use App\Modules\Patient\Http\Controllers\Admission\PatientRegistrationController;
use Illuminate\Support\Facades\Route;

/**
 * Patient registration routes — strictly restricted to the `admission` role only.
 */
Route::middleware(['auth', 'role:admission'])
    ->prefix('admission/patients')
    ->group(function (): void {
        Route::get('/', [PatientRegistrationController::class, 'index'])
            ->name('admission.patient.registrations.index');
        Route::post('/', [PatientRegistrationController::class, 'store'])
            ->name('admission.patient.registrations.store');
    });
