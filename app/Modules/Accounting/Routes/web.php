<?php

declare(strict_types=1);

use App\Modules\Accounting\Http\Controllers\Akuntansi\AccountingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:akuntansi,admin'])
    ->prefix('akuntansi/accounting')
    ->group(function (): void {
        Route::get('/reports', [AccountingController::class, 'reports'])->name('akuntansi.accounting.reports.index');
        Route::post('/journals', [AccountingController::class, 'storeJournal'])->name('akuntansi.accounting.journals.store');
    });
