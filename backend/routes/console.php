<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatically refresh stale LIVE/ESTIMATED bus states and prune expired raw GPS reports
Schedule::command('utransit:prune-gps')->everyTwoMinutes()->withoutOverlapping();
