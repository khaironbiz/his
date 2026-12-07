<?php

declare(strict_types=1);

use App\Modules\Master\Http\Controllers\Admin\HealthcareServiceController;
use App\Modules\Master\Http\Controllers\Admin\LocationController;
use App\Modules\Master\Http\Controllers\Admin\OrganizationController;
use App\Modules\Master\Http\Controllers\Admin\PayerController;
use App\Modules\Master\Http\Controllers\Admin\ProfessionController;
use App\Modules\Master\Http\Controllers\Admin\ScheduleSlotController;
use App\Modules\Master\Http\Controllers\Admin\TerminologyController;
use App\Modules\Master\Http\Controllers\KfaSubstanceController;
use Illuminate\Support\Facades\Route;

/**
 * HL7 FHIR R4 Organization, Location, HealthcareService & Schedule management routes — restricted to IAM Admin (`admin` role).
 */
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin/master')
    ->group(function (): void {
        Route::prefix('professions')->group(function (): void {
            Route::get('/', [ProfessionController::class, 'index'])->name('admin.master.professions.index');
            Route::post('/', [ProfessionController::class, 'store'])->name('admin.master.professions.store');
            Route::put('/{profession}', [ProfessionController::class, 'update'])->name('admin.master.professions.update');
            Route::patch('/{profession}/toggle', [ProfessionController::class, 'toggle'])->name('admin.master.professions.toggle');
            Route::delete('/{profession}', [ProfessionController::class, 'destroy'])->name('admin.master.professions.destroy');
        });

        Route::prefix('organizations')->group(function (): void {
            Route::get('/', [OrganizationController::class, 'index'])->name('admin.master.organizations.index');
            Route::post('/', [OrganizationController::class, 'store'])->name('admin.master.organizations.store');
            Route::get('/{organization}', [OrganizationController::class, 'show'])->name('admin.master.organizations.show');
            Route::put('/{organization}', [OrganizationController::class, 'update'])->name('admin.master.organizations.update');
            Route::get('/{organization}/fhir', [OrganizationController::class, 'fhirJson'])->name('admin.master.organizations.fhir');
        });

        Route::prefix('healthcare-services')->group(function (): void {
            Route::get('/', [HealthcareServiceController::class, 'index'])->name('admin.master.healthcare_services.index');
            Route::post('/', [HealthcareServiceController::class, 'store'])->name('admin.master.healthcare_services.store');
            Route::put('/{healthcareService}', [HealthcareServiceController::class, 'update'])->name('admin.master.healthcare_services.update');
            Route::patch('/{healthcareService}/toggle', [HealthcareServiceController::class, 'toggle'])->name('admin.master.healthcare_services.toggle');
            Route::get('/{healthcareService}/fhir', [HealthcareServiceController::class, 'fhirJson'])->name('admin.master.healthcare_services.fhir');
        });

        Route::prefix('locations')->group(function (): void {
            Route::get('/', [LocationController::class, 'index'])->name('admin.master.locations.index');
            Route::post('/', [LocationController::class, 'store'])->name('admin.master.locations.store');
            Route::get('/{location}', [LocationController::class, 'show'])->name('admin.master.locations.show');
            Route::put('/{location}', [LocationController::class, 'update'])->name('admin.master.locations.update');
            Route::patch('/{location}/status', [LocationController::class, 'updateStatus'])->name('admin.master.locations.update-status');
            Route::get('/{location}/fhir', [LocationController::class, 'fhirJson'])->name('admin.master.locations.fhir');
        });

        Route::prefix('schedules')->group(function (): void {
            Route::get('/', [ScheduleSlotController::class, 'index'])->name('admin.master.schedules.index');
            Route::post('/', [ScheduleSlotController::class, 'store'])->name('admin.master.schedules.store');
            Route::put('/{schedule}', [ScheduleSlotController::class, 'update'])->name('admin.master.schedules.update');
            Route::patch('/{schedule}/toggle', [ScheduleSlotController::class, 'toggle'])->name('admin.master.schedules.toggle');
            Route::post('/generate-slots', [ScheduleSlotController::class, 'generateSlots'])->name('admin.master.schedules.generate-slots');
            Route::post('/block-leave', [ScheduleSlotController::class, 'blockDoctorLeave'])->name('admin.master.schedules.block-leave');
            Route::get('/{schedule}/fhir', [ScheduleSlotController::class, 'scheduleFhirJson'])->name('admin.master.schedules.fhir');
        });

        Route::prefix('slots')->group(function (): void {
            Route::patch('/{slot}/toggle-block', [ScheduleSlotController::class, 'toggleSlotBlock'])->name('admin.master.slots.toggle-block');
            Route::get('/{slot}/fhir', [ScheduleSlotController::class, 'slotFhirJson'])->name('admin.master.slots.fhir');
        });

        Route::prefix('payers')->group(function (): void {
            Route::get('/', [PayerController::class, 'index'])->name('admin.master.payers.index');
            Route::post('/', [PayerController::class, 'store'])->name('admin.master.payers.store');
            Route::put('/{payer}', [PayerController::class, 'update'])->name('admin.master.payers.update');
            Route::patch('/{payer}/toggle', [PayerController::class, 'toggle'])->name('admin.master.payers.toggle');
            Route::post('/{payer}/plans', [PayerController::class, 'storePlan'])->name('admin.master.payers.plans.store');
        });

        Route::prefix('payer-plans')->group(function (): void {
            Route::put('/{payerPlan}', [PayerController::class, 'updatePlan'])->name('admin.master.payer_plans.update');
            Route::patch('/{payerPlan}/toggle', [PayerController::class, 'togglePlan'])->name('admin.master.payer_plans.toggle');
        });

        Route::prefix('code-systems')->group(function (): void {
            Route::get('/', [TerminologyController::class, 'index'])->name('admin.master.code_systems.index');
            Route::post('/', [TerminologyController::class, 'storeCodeSystem'])->name('admin.master.code_systems.store');
            Route::put('/{codeSystem}', [TerminologyController::class, 'updateCodeSystem'])->name('admin.master.code_systems.update');
        });

        Route::prefix('terminology-concepts')->group(function (): void {
            Route::post('/', [TerminologyController::class, 'storeConcept'])->name('admin.master.terminology_concepts.store');
            Route::put('/{concept}', [TerminologyController::class, 'updateConcept'])->name('admin.master.terminology_concepts.update');
            Route::patch('/{concept}/toggle', [TerminologyController::class, 'toggleConcept'])->name('admin.master.terminology_concepts.toggle');
        });
    });

/**
 * Global Master Zat Aktif (KFA BZA) on `master.terminology_concepts` — managed by Admin, Apoteker & Gudang Farmasi.
 */
Route::middleware(['auth', 'role:admin,apoteker,gudang_farmasi'])
    ->prefix('master/kfa-substances')
    ->group(function (): void {
        Route::get('/', [KfaSubstanceController::class, 'index'])->name('master.kfa_substances.index');
        Route::get('/search', [KfaSubstanceController::class, 'search'])->name('master.kfa_substances.search');
        Route::post('/', [KfaSubstanceController::class, 'store'])->name('master.kfa_substances.store');
        Route::put('/{concept}', [KfaSubstanceController::class, 'update'])->name('master.kfa_substances.update');
        Route::patch('/{concept}/toggle', [KfaSubstanceController::class, 'toggle'])->name('master.kfa_substances.toggle');
    });
