<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Perbarui status lisensi yankep.or.id + kuota user aktif di Redis setiap 1 jam (TTL Redis 24 jam)
Schedule::command('license:sync')
    ->hourly()
    ->withoutOverlapping();
