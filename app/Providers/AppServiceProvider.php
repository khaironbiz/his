<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Accounting\Listeners\PostCogsJournalOnMedicationDispensed;
use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Audit\Services\AuditEventLogger;
use App\Modules\Billing\Listeners\CreateChargeItemsOnMedicationDispensed;
use App\Modules\Clinical\Contracts\PatientAllergyCheckerInterface;
use App\Modules\Clinical\Services\PatientAllergyChecker;
use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;
use App\Modules\Procurement\Contracts\StockDeductionInterface;
use App\Modules\Procurement\Services\FefoStockService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditEventLoggerInterface::class, AuditEventLogger::class);
        $this->app->singleton(PatientAllergyCheckerInterface::class, PatientAllergyChecker::class);
        $this->app->singleton(StockDeductionInterface::class, FefoStockService::class);
    }

    public function boot(): void
    {
        Event::listen(MedicationDispensed::class, CreateChargeItemsOnMedicationDispensed::class);
        Event::listen(MedicationDispensed::class, PostCogsJournalOnMedicationDispensed::class);
    }
}
