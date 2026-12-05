<?php

declare(strict_types=1);

use App\Modules\Pharmacy\Http\Controllers\Apoteker\DispenseQueueController;
use App\Modules\Pharmacy\Http\Controllers\Dokter\PrescriptionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::prefix('dokter/pharmacy')
        ->middleware('role:dokter,admin')
        ->group(function (): void {
            Route::get('/medications/search', [PrescriptionController::class, 'searchMedications'])
                ->name('dokter.pharmacy.medications.search');
            Route::post('/prescriptions', [PrescriptionController::class, 'store'])
                ->name('dokter.pharmacy.prescriptions.store');
            Route::post('/items/{item}/stop', [PrescriptionController::class, 'stopItem'])
                ->name('dokter.pharmacy.items.stop');
            Route::post('/clarifications/{clarification}/respond', [PrescriptionController::class, 'respondClarification'])
                ->name('dokter.pharmacy.clarifications.respond');
        });

    Route::get('/dokter/pharmacy/prescriptions/{medicationRequest}/fhir', [PrescriptionController::class, 'fhirJson'])
        ->middleware('role:dokter,perawat,apoteker,admin')
        ->name('dokter.pharmacy.prescriptions.fhir');

    Route::prefix('apoteker/pharmacy')
        ->middleware('role:apoteker,admin')
        ->group(function (): void {
            Route::get('/queue', [DispenseQueueController::class, 'index'])
                ->name('apoteker.pharmacy.queue.index');
            Route::post('/items/{item}/reviews', [DispenseQueueController::class, 'review'])
                ->name('apoteker.pharmacy.reviews.store');
            Route::post('/items/{item}/clarifications', [DispenseQueueController::class, 'clarify'])
                ->name('apoteker.pharmacy.clarifications.store');
            Route::post('/prescriptions/{medicationRequest}/dispense', [DispenseQueueController::class, 'dispense'])
                ->name('apoteker.pharmacy.dispenses.store');
        });
});
