<?php

use Illuminate\Support\Facades\Schedule;

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pengingat SLA tiket: konfirmasi laporan < 30 menit JAM KERJA (PROTAP E0008).
// Dijalankan lewat cron: * * * * * cd /var/www/Custom-AMS && php artisan schedule:run
Schedule::command('ams:check-ticket-sla')->everyFiveMinutes()->withoutOverlapping();
