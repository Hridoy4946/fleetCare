<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DriverScoreController;
use App\Http\Controllers\FuelLogController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\TollExpenseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FleetCare — Motiur Rahman Mim (Member 4) routes
|--------------------------------------------------------------------------
|
| Feature 7  — Fuel logs and consumption anomaly detection   /fleet/fuel-logs
| Feature 8  — Toll and road expense claims                  /fleet/toll-expenses
| Feature 13 — Incident and accident reporting               /fleet/incidents
| Feature 16 — Driver performance scorecards                 /fleet/driver-scores
| Feature 17 — Fleet cost-per-kilometre dashboard            /fleet/analytics
|
| routes/web.php loads this file with one guarded require. Every URL here
| starts with /fleet and every route name starts with "fleet.", so nothing
| collides with teammate routes such as fuel-logs.index or analytics.index.
|
*/

Route::middleware(['auth'])->prefix('fleet')->name('fleet.')->group(function () {

    // -----------------------------------------------------------------------
    // Feature 7 — Fuel logs and consumption anomaly detection
    //   GET  /fleet/fuel-logs          fleet.fuel-logs.index   (?vehicle_id= &anomaly=1 &from= &to=)
    //   GET  /fleet/fuel-logs/create   fleet.fuel-logs.create
    //   POST /fleet/fuel-logs          fleet.fuel-logs.store
    // Role checks happen in the controller and StoreFuelLogRequest.
    // -----------------------------------------------------------------------
    Route::prefix('fuel-logs')->name('fuel-logs.')->controller(FuelLogController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
    });

    // -----------------------------------------------------------------------
    // Feature 8 — Toll and parking expenses with trip cost allocation
    //   GET    /fleet/toll-expenses                  fleet.toll-expenses.index   (?trip_id= &vehicle_id= &type=)
    //   GET    /fleet/toll-expenses/create           fleet.toll-expenses.create  (?trip_id= preselects a trip)
    //   POST   /fleet/toll-expenses                  fleet.toll-expenses.store
    //   GET    /fleet/toll-expenses/{id}/receipt     fleet.toll-expenses.receipt (access-checked file stream)
    //   DELETE /fleet/toll-expenses/{id}             fleet.toll-expenses.destroy (managers only)
    // -----------------------------------------------------------------------
    Route::prefix('toll-expenses')->name('toll-expenses.')->controller(TollExpenseController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('/{tollExpense}/receipt', 'receipt')->name('receipt');
        Route::delete('/{tollExpense}', 'destroy')->name('destroy');
    });

    // -----------------------------------------------------------------------
    // Feature 13 — Incident and accident reporting with photo proof
    //   GET   /fleet/incidents                         fleet.incidents.index         (?status= &severity= &category= &vehicle_id=)
    //   GET   /fleet/incidents/create                  fleet.incidents.create
    //   POST  /fleet/incidents                         fleet.incidents.store
    //   GET   /fleet/incidents/{incident}              fleet.incidents.show
    //   PATCH /fleet/incidents/{incident}/status       fleet.incidents.update-status (managers only)
    //   GET   /fleet/incidents/{incident}/photos/{i}   fleet.incidents.photo         (access-checked file stream)
    // -----------------------------------------------------------------------
    Route::prefix('incidents')->name('incidents.')->controller(IncidentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/{incident}', 'show')->name('show');
        Route::patch('/{incident}/status', 'updateStatus')->name('update-status');
        Route::get('/{incident}/photos/{index}', 'photo')->whereNumber('index')->name('photo');
    });

    // -----------------------------------------------------------------------
    // Feature 16 — Driver safety and performance scorecards
    //   GET  /fleet/driver-scores                 fleet.driver-scores.index        (?period=YYYY-MM; drivers are sent to their own card)
    //   POST /fleet/driver-scores/recalculate     fleet.driver-scores.recalculate  (managers only; period, optional driver_id)
    //   GET  /fleet/driver-scores/{driver}        fleet.driver-scores.show         (?period=YYYY-MM; managers or that driver)
    // Role checks happen in the controller.
    // -----------------------------------------------------------------------
    Route::prefix('driver-scores')->name('driver-scores.')->controller(DriverScoreController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/recalculate', 'recalculate')->middleware('throttle:6,1')->name('recalculate');
        Route::get('/{driver}', 'show')->where('driver', '[a-f0-9]{24}')->name('show');
    });

    // -----------------------------------------------------------------------
    // Feature 17 — Fleet cost-per-kilometre dashboard (managers only)
    //   GET /fleet/analytics          fleet.analytics.index   (?start_date= &end_date= &vehicle_id= &department=)
    //   GET /fleet/analytics/export   fleet.analytics.export  (same filters, per-vehicle CSV)
    // Methods are appended to the shared AnalyticsController; its /analytics
    // routes in web.php are unchanged. Role checks happen in the controller.
    // -----------------------------------------------------------------------
    Route::prefix('analytics')->name('analytics.')->controller(AnalyticsController::class)->group(function () {
        Route::get('/', 'fleetCost')->name('index');
        Route::get('/export', 'exportFleetCost')->middleware('throttle:20,1')->name('export');
    });

});
