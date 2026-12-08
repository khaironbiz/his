<?php

declare(strict_types=1);

use App\Modules\Master\Http\Controllers\Admin\DocumentSequenceController;
use App\Modules\Master\Http\Controllers\Admin\HealthcareServiceController;
use App\Modules\Master\Http\Controllers\Admin\HealthcareServiceLocationController;
use App\Modules\Master\Http\Controllers\Admin\LocationController;
use App\Modules\Master\Http\Controllers\Admin\OrganizationController;
use App\Modules\Master\Http\Controllers\Admin\OrganizationManagerController;
use App\Modules\Master\Http\Controllers\Admin\PayerController;
use App\Modules\Master\Http\Controllers\Admin\PractitionerController;
use App\Modules\Master\Http\Controllers\Admin\PractitionerRoleController;
use App\Modules\Master\Http\Controllers\Admin\ProfessionController;
use App\Modules\Master\Http\Controllers\Admin\ScheduleSlotController;
use App\Modules\Master\Http\Controllers\Admin\TenantSettingController;
use App\Modules\Master\Http\Controllers\Admin\TerminologyController;
use App\Modules\Master\Http\Controllers\KfaSubstanceController;
use App\Modules\Master\Http\Controllers\OrgManager\LocationController as OrgManagerLocationController;
use App\Modules\Master\Http\Controllers\OrgManager\OrganizationWorkspaceController as OrgManagerOrganizationController;
use App\Modules\Master\Http\Controllers\OrgManager\ScheduleSlotController as OrgManagerScheduleSlotController;
use App\Modules\Master\Http\Controllers\OrgManager\StaffController as OrgManagerStaffController;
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

        Route::prefix('practitioners')->group(function (): void {
            Route::get('/', [PractitionerController::class, 'index'])->name('admin.master.practitioners.index');
            Route::post('/', [PractitionerController::class, 'store'])->name('admin.master.practitioners.store');
            Route::get('/search-users', [PractitionerController::class, 'searchUsers'])->name('admin.master.practitioners.search-users');
            Route::get('/{practitioner}', [PractitionerController::class, 'show'])->name('admin.master.practitioners.show');
            Route::put('/{practitioner}', [PractitionerController::class, 'update'])->name('admin.master.practitioners.update');
            Route::patch('/{practitioner}/toggle', [PractitionerController::class, 'toggle'])->name('admin.master.practitioners.toggle');
            Route::put('/{practitioner}/link-user', [PractitionerController::class, 'linkUser'])->name('admin.master.practitioners.link-user');
            Route::get('/{practitioner}/fhir', [PractitionerController::class, 'fhirJson'])->name('admin.master.practitioners.fhir');

            Route::post('/{practitioner}/roles', [PractitionerRoleController::class, 'store'])->name('admin.master.practitioners.roles.store');
            Route::put('/{practitioner}/roles/{practitionerRole}', [PractitionerRoleController::class, 'update'])->name('admin.master.practitioners.roles.update');
            Route::patch('/{practitioner}/roles/{practitionerRole}/primary', [PractitionerRoleController::class, 'setPrimary'])->name('admin.master.practitioners.roles.primary');
            Route::patch('/{practitioner}/roles/{practitionerRole}/toggle', [PractitionerRoleController::class, 'toggle'])->name('admin.master.practitioners.roles.toggle');
            Route::delete('/{practitioner}/roles/{practitionerRole}', [PractitionerRoleController::class, 'destroy'])->name('admin.master.practitioners.roles.destroy');
            Route::get('/{practitioner}/roles/{practitionerRole}/fhir', [PractitionerRoleController::class, 'fhirJson'])->name('admin.master.practitioners.roles.fhir');
        });

        Route::prefix('organizations')->group(function (): void {
            Route::get('/', [OrganizationController::class, 'index'])->name('admin.master.organizations.index');
            Route::post('/', [OrganizationController::class, 'store'])->name('admin.master.organizations.store');
            Route::get('/{organization}', [OrganizationController::class, 'show'])->name('admin.master.organizations.show');
            Route::put('/{organization}', [OrganizationController::class, 'update'])->name('admin.master.organizations.update');
            Route::get('/{organization}/fhir', [OrganizationController::class, 'fhirJson'])->name('admin.master.organizations.fhir');

            Route::get('/{organization}/managers/search-users', [OrganizationManagerController::class, 'searchUsers'])->name('admin.master.organizations.managers.search-users');
            Route::post('/{organization}/managers', [OrganizationManagerController::class, 'store'])->name('admin.master.organizations.managers.store');
            Route::put('/{organization}/managers/{manager}', [OrganizationManagerController::class, 'update'])->name('admin.master.organizations.managers.update');
            Route::patch('/{organization}/managers/{manager}/toggle', [OrganizationManagerController::class, 'toggle'])->name('admin.master.organizations.managers.toggle');
            Route::delete('/{organization}/managers/{manager}', [OrganizationManagerController::class, 'destroy'])->name('admin.master.organizations.managers.destroy');
        });

        Route::prefix('healthcare-services')->group(function (): void {
            Route::get('/', [HealthcareServiceController::class, 'index'])->name('admin.master.healthcare_services.index');
            Route::post('/', [HealthcareServiceController::class, 'store'])->name('admin.master.healthcare_services.store');
            Route::get('/{healthcareService}', [HealthcareServiceController::class, 'show'])->name('admin.master.healthcare_services.show');
            Route::put('/{healthcareService}', [HealthcareServiceController::class, 'update'])->name('admin.master.healthcare_services.update');
            Route::put('/{healthcareService}/hours', [HealthcareServiceController::class, 'updateHours'])->name('admin.master.healthcare_services.hours.update');
            Route::patch('/{healthcareService}/toggle', [HealthcareServiceController::class, 'toggle'])->name('admin.master.healthcare_services.toggle');
            Route::get('/{healthcareService}/fhir', [HealthcareServiceController::class, 'fhirJson'])->name('admin.master.healthcare_services.fhir');

            Route::post('/{healthcareService}/locations', [HealthcareServiceLocationController::class, 'store'])->name('admin.master.healthcare_services.locations.store');
            Route::put('/{healthcareService}/locations/{serviceLocation}', [HealthcareServiceLocationController::class, 'update'])->name('admin.master.healthcare_services.locations.update');
            Route::patch('/{healthcareService}/locations/{serviceLocation}/primary', [HealthcareServiceLocationController::class, 'setPrimary'])->name('admin.master.healthcare_services.locations.primary');
            Route::patch('/{healthcareService}/locations/{serviceLocation}/toggle', [HealthcareServiceLocationController::class, 'toggle'])->name('admin.master.healthcare_services.locations.toggle');
            Route::delete('/{healthcareService}/locations/{serviceLocation}', [HealthcareServiceLocationController::class, 'destroy'])->name('admin.master.healthcare_services.locations.destroy');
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

        Route::prefix('document-sequences')->group(function (): void {
            Route::get('/', [DocumentSequenceController::class, 'index'])->name('admin.master.document_sequences.index');
            Route::post('/', [DocumentSequenceController::class, 'store'])->name('admin.master.document_sequences.store');
            Route::put('/{documentSequence}', [DocumentSequenceController::class, 'update'])->name('admin.master.document_sequences.update');
            Route::delete('/{documentSequence}', [DocumentSequenceController::class, 'destroy'])->name('admin.master.document_sequences.destroy');
        });

        Route::prefix('settings')->group(function (): void {
            Route::get('/', [TenantSettingController::class, 'index'])->name('admin.master.settings.index');
            Route::post('/license/activate', [TenantSettingController::class, 'activateLicense'])->name('admin.master.settings.license.activate');
            Route::put('/{group}', [TenantSettingController::class, 'updateGroup'])->name('admin.master.settings.update-group');
            Route::post('/{group}/reset', [TenantSettingController::class, 'resetGroup'])->name('admin.master.settings.reset-group');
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

/**
 * Organization Manager scoped workspace routes — restricted to `org_manager` active role
 * and enforced per-organization subtree via `OrganizationScopeInterface`.
 */
Route::middleware(['auth', 'role:org_manager'])
    ->prefix('org-manager')
    ->group(function (): void {
        Route::prefix('organizations')->group(function (): void {
            Route::get('/', [OrgManagerOrganizationController::class, 'index'])->name('org_manager.organizations.index');
            Route::post('/', [OrgManagerOrganizationController::class, 'store'])->name('org_manager.organizations.store');
            Route::get('/{organization}', [OrgManagerOrganizationController::class, 'show'])->name('org_manager.organizations.show');
            Route::put('/{organization}', [OrgManagerOrganizationController::class, 'update'])->name('org_manager.organizations.update');
        });

        Route::prefix('locations')->group(function (): void {
            Route::get('/', [OrgManagerLocationController::class, 'index'])->name('org_manager.locations.index');
            Route::post('/', [OrgManagerLocationController::class, 'store'])->name('org_manager.locations.store');
            Route::put('/{location}', [OrgManagerLocationController::class, 'update'])->name('org_manager.locations.update');
            Route::patch('/{location}/status', [OrgManagerLocationController::class, 'updateStatus'])->name('org_manager.locations.update-status');
        });

        Route::prefix('schedules')->group(function (): void {
            Route::get('/', [OrgManagerScheduleSlotController::class, 'index'])->name('org_manager.schedules.index');
            Route::post('/', [OrgManagerScheduleSlotController::class, 'store'])->name('org_manager.schedules.store');
            Route::patch('/{schedule}/toggle', [OrgManagerScheduleSlotController::class, 'toggle'])->name('org_manager.schedules.toggle');
            Route::post('/generate-slots', [OrgManagerScheduleSlotController::class, 'generateSlots'])->name('org_manager.schedules.generate-slots');
        });

        Route::prefix('slots')->group(function (): void {
            Route::patch('/{slot}/toggle-block', [OrgManagerScheduleSlotController::class, 'toggleSlotBlock'])->name('org_manager.slots.toggle-block');
        });

        Route::prefix('staff')->group(function (): void {
            Route::get('/', [OrgManagerStaffController::class, 'index'])->name('org_manager.staff.index');
            Route::post('/', [OrgManagerStaffController::class, 'store'])->name('org_manager.staff.store');
            Route::patch('/{practitionerRole}/toggle', [OrgManagerStaffController::class, 'toggle'])->name('org_manager.staff.toggle');
        });
    });
