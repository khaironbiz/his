<?php

declare(strict_types=1);

use App\Modules\Clinical\Http\Controllers\Admission\AppointmentController;
use App\Modules\Clinical\Http\Controllers\Admission\BedManagementController;
use App\Modules\Clinical\Http\Controllers\Admission\EncounterController as AdmissionEncounterController;
use App\Modules\Clinical\Http\Controllers\Dokter\EncounterQueueController as DokterEncounterQueueController;
use App\Modules\Clinical\Http\Controllers\Dokter\EncounterWorkspaceController;
use App\Modules\Clinical\Http\Controllers\Perawat\EncounterQueueController as PerawatEncounterQueueController;
use App\Modules\Clinical\Http\Controllers\Perawat\ObservationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    // Admisi: Manajemen Encounter & Booking Antrean Slot (strictly `admission` ONLY)
    Route::prefix('admission/clinical')
        ->middleware('role:admission')
        ->group(function (): void {
            Route::get('/encounters', [AdmissionEncounterController::class, 'index'])
                ->name('admission.clinical.encounters.index');
            Route::post('/encounters', [AdmissionEncounterController::class, 'store'])
                ->name('admission.clinical.encounters.store');
            Route::get('/encounters/{encounter}', [AdmissionEncounterController::class, 'show'])
                ->name('admission.clinical.encounters.show');
            Route::patch('/encounters/{encounter}/status', [AdmissionEncounterController::class, 'updateStatus'])
                ->name('admission.clinical.encounters.update-status');
            Route::post('/encounters/{encounter}/transfer-location', [AdmissionEncounterController::class, 'transferLocation'])
                ->name('admission.clinical.encounters.transfer-location');
            Route::patch('/encounters/{encounter}/dpjp', [AdmissionEncounterController::class, 'updateDpjp'])
                ->name('admission.clinical.encounters.update-dpjp');

            Route::get('/appointments', [AppointmentController::class, 'index'])
                ->name('admission.clinical.appointments.index');
            Route::post('/appointments', [AppointmentController::class, 'store'])
                ->name('admission.clinical.appointments.store');
            Route::post('/appointments/{appointment}/check-in', [AppointmentController::class, 'checkIn'])
                ->name('admission.clinical.appointments.check-in');
            Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
                ->name('admission.clinical.appointments.cancel');

            Route::get('/beds', [BedManagementController::class, 'index'])
                ->name('admission.clinical.beds.index');
            Route::post('/beds/{bed}/assign', [BedManagementController::class, 'assign'])
                ->name('admission.clinical.beds.assign');
            Route::patch('/beds/{bed}/mark-ready', [BedManagementController::class, 'markReady'])
                ->name('admission.clinical.beds.mark-ready');
        });

    // HL7 FHIR R4 Encounter JSON endpoint
    Route::get('/clinical/encounters/{encounter}/fhir', [AdmissionEncounterController::class, 'fhirJson'])
        ->middleware('role:admission,dokter,perawat,admin')
        ->name('clinical.encounters.fhir');

    // Perawat: Daftar Kunjungan Aktif & Catatan Observasi LOINC
    Route::prefix('perawat/clinical')
        ->middleware('role:perawat,dokter,admin')
        ->group(function (): void {
            Route::get('/encounters', [PerawatEncounterQueueController::class, 'index'])
                ->name('perawat.clinical.encounters.index');
            Route::patch('/encounters/{encounter}/stage', [PerawatEncounterQueueController::class, 'updateStage'])
                ->name('perawat.clinical.encounters.update-stage');
            Route::get('/encounters/{encounter}/observations', [ObservationController::class, 'index'])
                ->name('perawat.clinical.observations.index');
            Route::post('/encounters/{encounter}/observations', [ObservationController::class, 'store'])
                ->name('perawat.clinical.observations.store');
        });

    // Dokter: Daftar Kunjungan Aktif & Workspace CPPT SOAP
    Route::prefix('dokter/clinical')
        ->middleware('role:dokter,perawat,admin')
        ->group(function (): void {
            Route::get('/encounters', [DokterEncounterQueueController::class, 'index'])
                ->name('dokter.clinical.encounters.index');
            Route::patch('/encounters/{encounter}/stage', [DokterEncounterQueueController::class, 'updateStage'])
                ->name('dokter.clinical.encounters.update-stage');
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
