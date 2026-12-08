<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\Admin\InpatientTariffController;
use App\Modules\Billing\Http\Controllers\Kasir\BillingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:kasir,admin'])
    ->prefix('kasir/billing')
    ->group(function (): void {
        Route::get('/invoices', [BillingController::class, 'index'])->name('kasir.billing.invoices.index');
        Route::post('/invoices/{invoice}/pay', [BillingController::class, 'pay'])->name('kasir.billing.payments.store');
    });

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin/billing/inpatient-tariffs')
    ->group(function (): void {
        Route::get('/', [InpatientTariffController::class, 'index'])->name('admin.billing.inpatient_tariffs.index');
        Route::post('/', [InpatientTariffController::class, 'store'])->name('admin.billing.inpatient_tariffs.store');
        Route::post('/seed-defaults', [InpatientTariffController::class, 'seedDefaults'])->name('admin.billing.inpatient_tariffs.seed-defaults');
        Route::put('/{tariff}', [InpatientTariffController::class, 'update'])->name('admin.billing.inpatient_tariffs.update');
        Route::patch('/{tariff}/toggle', [InpatientTariffController::class, 'toggle'])->name('admin.billing.inpatient_tariffs.toggle');
    });
