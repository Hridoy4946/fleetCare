<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| FleetCare — Console / Scheduled Alert Tasks
|--------------------------------------------------------------------------
*/

\Illuminate\Support\Facades\Artisan::command('fleet:maintenance-alert', function () {
    $counts = app(\App\Services\FleetAlertService::class)->refresh();
    $this->info('Maintenance warnings: '.$counts['maintenance'].'; reorder warnings: '.$counts['reorder']);
})->purpose('Refresh deduplicated maintenance and inventory alert snapshots');

Schedule::command('fleet:maintenance-alert')
    ->dailyAt('06:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping();

// Fuel anomaly command is auto-discovered from app/Console/Commands.
Schedule::command('fleet:check-fuel-anomalies')->dailyAt('06:30')->timezone('Asia/Dhaka')->withoutOverlapping();

// Feature 15 — Insurance Policy & Expiry Notification Pipeline
Schedule::command('fleet:check-insurance-expiry')->dailyAt('07:00')->timezone('Asia/Dhaka')->withoutOverlapping();
Schedule::call(function () {
    \Illuminate\Support\Facades\DB::connection('mongodb')->command(['ping'=>1]);
})->everyFiveMinutes()->name('mongodb-heartbeat')->withoutOverlapping();
