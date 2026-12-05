<?php

declare(strict_types=1);

use App\Modules\Clinical\Http\Controllers\Dokter\EncounterWorkspaceController;
use App\Modules\Clinical\Http\Controllers\Perawat\ObservationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::prefix('perawat/clinical')
        ->middleware('role:perawat,dokter,admin')
        ->group(function (): void {
            Route::get('/encounters/{encounter}/observations', [ObservationController::class, 'index'])
                ->name('perawat.clinical.observations.index');
            Route::post('/encounters/{encounter}/observations', [ObservationController::class, 'store'])
                ->name('perawat.clinical.observations.store');
        });

    Route::prefix('dokter/clinical')
        ->middleware('role:dokter,perawat,admin')
        ->group(function (): void {
            Route::get('/encounters/{encounter}', [EncounterWorkspaceController::class, 'show'])
                ->name('dokter.clinical.encounters.show');
            Route::post('/encounters/{encounter}/soap', [EncounterWorkspaceController::class, 'storeSoap'])
                ->name('dokter.clinical.soap.store');
            Route::get('/notes/{clinicalNote}/fhir', [EncounterWorkspaceController::class, 'noteFhirJson'])
                ->name('dokter.clinical.notes.fhir');
        });

    Route::post('/dokter/clinical/notes/{clinicalNote}/verify-dpjp', [EncounterWorkspaceController::class, 'verifyDpjp'])
        ->middleware('role:dokter')
        ->name('dokter.clinical.notes.verify-dpjp');
});
