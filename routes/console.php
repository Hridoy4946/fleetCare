<?php

use App\Services\InsuranceExpiryService;
use App\Services\MaintenanceThresholdService;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| FleetCare — Console / Scheduled Task Routes
|--------------------------------------------------------------------------
|
| All Artisan commands and scheduled jobs are registered here.
| Run the scheduler via: php artisan schedule:run  (cron: * * * * *)
|
*/

// Executable implementation for Feature 11. Safe to repeat; alerts are upserted.
\Illuminate\Support\Facades\Artisan::command('fleet:maintenance-alert', function () {
    $summary = app(MaintenanceThresholdService::class)->scanFleet();
    $this->info("Scanned {$summary['vehicles_scanned']} vehicles; {$summary['alerts_active']} active warnings.");
})->purpose('Scan fleet mileage and calendar service thresholds');

// ===========================================================================
// 1. MAINTENANCE ALERT — Nightly check for overdue / approaching service
// ===========================================================================

/**
 * Every night at 06:00 AM — email fleet managers about maintenance-overdue vehicles.
 *
 * Command: php artisan fleet:maintenance-alert
 */
Schedule::command('fleet:maintenance-alert')
    ->dailyAt('06:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/maintenance-alert.log'));

// ===========================================================================
// 2. INSURANCE / REGISTRATION EXPIRY ALERT — Daily
// ===========================================================================

/**
 * Every morning at 07:00 AM — notify about expiring insurance / registrations.
 *
 * Command: php artisan fleet:expiry-alert
 */
Schedule::command('fleet:expiry-alert')
    ->dailyAt('07:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/expiry-alert.log'));

// ===========================================================================
// 3. DRIVER DOCUMENT EXPIRY ALERT — Every Monday at 08:00
// ===========================================================================

/**
 * Weekly on Monday — notify HR about expiring driver licenses and medical clearances.
 */
Schedule::command('fleet:driver-expiry-alert')
    ->weeklyOn(1, '08:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/driver-expiry.log'));

// ===========================================================================
// 4. MONTHLY ANALYTICS REPORT — 1st of every month at 08:30
// ===========================================================================

/**
 * First day of every month — generate and email a PDF cost-per-km + fuel
 * efficiency report to fleet managers.
 */
Schedule::command('fleet:monthly-report')
    ->monthlyOn(1, '08:30')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/monthly-report.log'));

// ===========================================================================
// 5. AUDIT LOG ARCHIVAL — Weekly Sunday midnight
// ===========================================================================

/**
 * Archive audit logs older than 90 days to a compressed cold-storage collection.
 */
Schedule::command('fleet:archive-audit-logs')
    ->weeklyOn(0, '00:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping()
    ->runInBackground();

// ===========================================================================
// 6. DATABASE HEARTBEAT CHECK — Every 5 minutes (monitoring)
// ===========================================================================
Schedule::call(function () {
    try {
        \Illuminate\Support\Facades\DB::connection('mongodb')->command(['ping' => 1]);
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::critical('MongoDB connection lost', [
            'error' => $e->getMessage(),
        ]);
    }
})->everyFiveMinutes()->name('mongodb-heartbeat')->withoutOverlapping();

