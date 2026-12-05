<?php

declare(strict_types=1);

use App\Http\Controllers\Api\LicenseUsersApiController;
use Illuminate\Support\Facades\Route;

// Server-to-server API untuk dibaca oleh yankep.or.id (autentikasi via Bearer License Key atau X-Yankep-Api-Secret)
Route::get('/license/current-users', LicenseUsersApiController::class)
    ->middleware('throttle:60,1')
    ->name('api.license.current-users');
