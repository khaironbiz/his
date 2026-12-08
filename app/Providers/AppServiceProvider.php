<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Accounting\Listeners\PostCogsJournalOnMedicationDispensed;
use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Audit\Services\AuditEventLogger;
use App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface;
use App\Modules\Billing\Listeners\CreateChargeItemsOnMedicationDispensed;
use App\Modules\Billing\Services\InpatientTariffService;
use App\Modules\Clinical\Contracts\PatientAllergyCheckerInterface;
use App\Modules\Clinical\Domain\Events\AppointmentBooked;
use App\Modules\Clinical\Domain\Events\AppointmentCancelled;
use App\Modules\Clinical\Domain\Events\EncounterCancelled;
use App\Modules\Clinical\Domain\Events\EncounterDischarged;
use App\Modules\Clinical\Domain\Events\EncounterLocationAssigned;
use App\Modules\Clinical\Domain\Events\EncounterLocationTransferred;
use App\Modules\Clinical\Services\PatientAllergyChecker;
use App\Modules\IAM\Listeners\SyncOrgManagerRoleOnOrganizationManagerChanged;
use App\Modules\Master\Contracts\BedBoardLookupInterface;
use App\Modules\Master\Contracts\BedStatusTransitionInterface;
use App\Modules\Master\Contracts\DocumentSequenceGeneratorInterface;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Master\Contracts\KfaSubstanceCatalogInterface;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Contracts\PractitionerLookupInterface;
use App\Modules\Master\Contracts\TenantSettingsInterface;
use App\Modules\Master\Domain\Events\HealthcareServiceUpdated;
use App\Modules\Master\Domain\Events\LocationUpdated;
use App\Modules\Master\Domain\Events\OrganizationManagerAssigned;
use App\Modules\Master\Domain\Events\OrganizationManagerRevoked;
use App\Modules\Master\Domain\Events\OrganizationUpdated;
use App\Modules\Master\Domain\Events\PractitionerUpdated;
use App\Modules\Master\Listeners\SyncBedStatusOnEncounterEvents;
use App\Modules\Master\Listeners\SyncHealthcareServiceFhirOnMasterChanged;
use App\Modules\Master\Listeners\SyncPractitionerRoleFhirOnMasterChanged;
use App\Modules\Master\Listeners\SyncScheduleSlotOnAppointmentEvents;
use App\Modules\Master\Services\BedBoardLookupService;
use App\Modules\Master\Services\BedStatusTransitionService;
use App\Modules\Master\Services\DocumentSequenceService;
use App\Modules\Master\Services\EncounterMasterLookupService;
use App\Modules\Master\Services\KfaSubstanceService;
use App\Modules\Master\Services\OrganizationScopeService;
use App\Modules\Master\Services\PractitionerLookupService;
use App\Modules\Master\Services\TenantSettingService;
use App\Modules\Patient\Contracts\PatientLookupInterface;
use App\Modules\Patient\Services\PatientLookupService;
use App\Modules\Pharmacy\Contracts\MedicationCatalogReaderInterface;
use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;
use App\Modules\Pharmacy\Listeners\SyncMedicationCatalogOnSupplyItemCreated;
use App\Modules\Pharmacy\Listeners\SyncMedicationCatalogOnSupplyItemUpdated;
use App\Modules\Pharmacy\Services\MedicationCatalogService;
use App\Modules\Procurement\Contracts\ManufacturerReaderInterface;
use App\Modules\Procurement\Contracts\StockDeductionInterface;
use App\Modules\Procurement\Contracts\VendorReaderInterface;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemCreated;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemUpdated;
use App\Modules\Procurement\Services\FefoStockService;
use App\Modules\Procurement\Services\ManufacturerService;
use App\Modules\Procurement\Services\VendorService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditEventLoggerInterface::class, AuditEventLogger::class);
        $this->app->singleton(PatientAllergyCheckerInterface::class, PatientAllergyChecker::class);
        $this->app->singleton(StockDeductionInterface::class, FefoStockService::class);
        $this->app->singleton(ManufacturerReaderInterface::class, ManufacturerService::class);
        $this->app->singleton(VendorReaderInterface::class, VendorService::class);
        $this->app->singleton(MedicationCatalogReaderInterface::class, MedicationCatalogService::class);
        $this->app->singleton(KfaSubstanceCatalogInterface::class, KfaSubstanceService::class);
        $this->app->singleton(BedBoardLookupInterface::class, BedBoardLookupService::class);
        $this->app->singleton(BedStatusTransitionInterface::class, BedStatusTransitionService::class);
        $this->app->singleton(DocumentSequenceGeneratorInterface::class, DocumentSequenceService::class);
        $this->app->singleton(EncounterMasterLookupInterface::class, EncounterMasterLookupService::class);
        $this->app->singleton(PractitionerLookupInterface::class, PractitionerLookupService::class);
        $this->app->singleton(OrganizationScopeInterface::class, OrganizationScopeService::class);
        $this->app->singleton(TenantSettingsInterface::class, TenantSettingService::class);
        $this->app->singleton(PatientLookupInterface::class, PatientLookupService::class);
        $this->app->singleton(InpatientRoomTariffReaderInterface::class, InpatientTariffService::class);
    }

    public function boot(): void
    {
        Event::listen(MedicationDispensed::class, CreateChargeItemsOnMedicationDispensed::class);
        Event::listen(MedicationDispensed::class, PostCogsJournalOnMedicationDispensed::class);
        Event::listen(PharmacySupplyItemCreated::class, SyncMedicationCatalogOnSupplyItemCreated::class);
        Event::listen(PharmacySupplyItemUpdated::class, SyncMedicationCatalogOnSupplyItemUpdated::class);

        Event::listen(EncounterLocationAssigned::class, [SyncBedStatusOnEncounterEvents::class, 'handleAssigned']);
        Event::listen(EncounterLocationTransferred::class, [SyncBedStatusOnEncounterEvents::class, 'handleTransferred']);
        Event::listen(EncounterDischarged::class, [SyncBedStatusOnEncounterEvents::class, 'handleDischarged']);
        Event::listen(EncounterCancelled::class, [SyncBedStatusOnEncounterEvents::class, 'handleCancelled']);

        Event::listen(AppointmentBooked::class, [SyncScheduleSlotOnAppointmentEvents::class, 'handleBooked']);
        Event::listen(AppointmentCancelled::class, [SyncScheduleSlotOnAppointmentEvents::class, 'handleCancelled']);

        Event::listen(OrganizationManagerAssigned::class, [SyncOrgManagerRoleOnOrganizationManagerChanged::class, 'handleAssigned']);
        Event::listen(OrganizationManagerRevoked::class, [SyncOrgManagerRoleOnOrganizationManagerChanged::class, 'handleRevoked']);

        Event::listen(LocationUpdated::class, [SyncHealthcareServiceFhirOnMasterChanged::class, 'handleLocationUpdated']);
        Event::listen(OrganizationUpdated::class, [SyncHealthcareServiceFhirOnMasterChanged::class, 'handleOrganizationUpdated']);

        Event::listen(PractitionerUpdated::class, [SyncPractitionerRoleFhirOnMasterChanged::class, 'handlePractitionerUpdated']);
        Event::listen(OrganizationUpdated::class, [SyncPractitionerRoleFhirOnMasterChanged::class, 'handleOrganizationUpdated']);
        Event::listen(HealthcareServiceUpdated::class, [SyncPractitionerRoleFhirOnMasterChanged::class, 'handleHealthcareServiceUpdated']);
        Event::listen(LocationUpdated::class, [SyncPractitionerRoleFhirOnMasterChanged::class, 'handleLocationUpdated']);
    }
}
