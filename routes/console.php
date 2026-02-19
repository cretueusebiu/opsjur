<?php

use App\Jobs\RunDailyDigest;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new RunDailyDigest)
    ->dailyAt(config('opsjur.digest.time', '07:00'))
    ->timezone(config('opsjur.digest.timezone', 'UTC'))
    ->name('run-daily-digest')
    ->withoutOverlapping();
