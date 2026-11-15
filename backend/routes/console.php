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

// The uploaded project did not define fleet:expiry-alert or fleet:driver-expiry-alert.
// Re-enable their schedules when the owning feature supplies these commands.
