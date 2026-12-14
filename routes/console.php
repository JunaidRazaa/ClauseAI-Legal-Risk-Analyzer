<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('contracts:check-renewals')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/renewal-scheduler.log'));
