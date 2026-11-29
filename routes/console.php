<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Cronjob Pengingat WhatsApp untuk Pengajuan ESS yang belum di-approve.
 * Dijalankan otomatis setiap hari pukul 08:30 WIB.
 */
Schedule::command('ess:send-pending-approval-reminders')
    ->dailyAt('08:00')
    ->name('ess-send-pending-approval-reminders')
    ->withoutOverlapping()
    ->runInBackground();

