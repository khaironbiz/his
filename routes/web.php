<?php

declare(strict_types=1);

use App\Http\Controllers\LicenseController;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome', [
        'tenant' => TenantContext::tenant(),
    ]);
})->name('workspace.home');

Route::get('/license/activate', [LicenseController::class, 'show'])->name('license.activate');
Route::post('/license/activate', [LicenseController::class, 'store'])
    ->middleware(['auth', 'role:admin'])
    ->name('license.activate.store');
Route::post('/license/recover', [LicenseController::class, 'recover'])
    ->middleware('throttle:10,1')
    ->name('license.recover');
