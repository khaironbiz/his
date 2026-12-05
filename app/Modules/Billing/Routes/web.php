<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\Kasir\BillingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:kasir,admin'])
    ->prefix('kasir/billing')
    ->group(function (): void {
        Route::get('/invoices', [BillingController::class, 'index'])->name('kasir.billing.invoices.index');
        Route::post('/invoices/{invoice}/pay', [BillingController::class, 'pay'])->name('kasir.billing.payments.store');
    });
