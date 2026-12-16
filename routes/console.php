<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tenants:run tenants:send-booking-alerts')
    ->everyMinute()
    ->timezone('UTC')
    ->runInBackground()
    ->withoutOverlapping(5);

Schedule::command('tenants:run tenants:send-appointment-reminders')
    ->everyMinute()
    ->timezone('UTC')
    ->runInBackground()
    ->withoutOverlapping(5);

Schedule::command('tenants:run tenants:send-session-expiry-alerts')
    ->everyMinute()
    ->timezone('UTC')
    ->runInBackground()
    ->withoutOverlapping(5);

Schedule::command('tenants:cleanup-expired')
    ->dailyAt('03:00')
    ->timezone('UTC')
    ->withoutOverlapping(60);
