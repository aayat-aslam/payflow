<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Confirms payments when the customer closed the page and no webhook arrived.
Schedule::command('payments:sync --hours=24')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('payments:expire-checkouts')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Finishes refunds that were pending or whose result never arrived.
Schedule::command('refunds:sync')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
