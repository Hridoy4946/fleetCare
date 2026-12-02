<?php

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
| Feature 17 — Fleet cost and performance analytics          /fleet/analytics
|
| routes/web.php loads this file with one guarded require. Every URL here
| starts with /fleet and every route name starts with "fleet.", so nothing
| collides with teammate routes such as fuel-logs.index or analytics.index.
|
| Each module has a placeholder index (Route::view, safe for route:cache).
| Replace it with a controller action when the feature is built.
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
    // Feature 16 — Driver performance scorecards
    // (managers see every driver; a driver sees only their own scorecard)
    // -----------------------------------------------------------------------
    Route::prefix('driver-scores')->name('driver-scores.')->group(function () {
        Route::view('/', 'motiur.placeholder', [
            'feature' => 16,
            'module'  => 'Driver Scorecards',
        ])->name('index');
    });

    // -----------------------------------------------------------------------
    // Feature 17 — Fleet cost and performance analytics (managers only)
    // -----------------------------------------------------------------------
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::view('/', 'motiur.placeholder', [
            'feature' => 17,
            'module'  => 'Fleet Analytics',
        ])->name('index');
    });

});
