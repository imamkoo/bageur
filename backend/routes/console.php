<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('communities:expire-payments')->everyMinute()->withoutOverlapping();
Schedule::command('registrations:expire-unpaid')->everyTenMinutes()->withoutOverlapping();
Schedule::command('communities:dispatch-deliveries')->everyMinute()->withoutOverlapping();
Schedule::command('voucher-orders:expire')->everyMinute()->withoutOverlapping();
Schedule::command('whatsapp:prune-otp-codes')->daily();
