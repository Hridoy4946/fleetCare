<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| FleetCare — Console / Scheduled Alert Tasks
|--------------------------------------------------------------------------
*/

Schedule::command('fleet:maintenance-alert')
    ->dailyAt('06:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('fleet:expiry-alert')
    ->dailyAt('07:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('fleet:driver-expiry-alert')
    ->weeklyOn(1, '08:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping();

