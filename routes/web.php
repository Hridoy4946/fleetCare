<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\FuelLogController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FleetCare — Web Routes
|--------------------------------------------------------------------------
|
| All Blade UI routes are defined here.
| Auth routes are public; all application routes are behind [auth] middleware.
| Role-sensitive views are further guarded by Laravel Gates in controllers.
|
*/

// ===========================================================================
// 1. AUTHENTICATION ROUTES (Public)
// ===========================================================================
Route::middleware('guest')->group(function () {
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// ===========================================================================
// 2. AUTHENTICATED APPLICATION ROUTES
// ===========================================================================
Route::middleware(['auth'])->group(function () {

    // -----------------------------------------------------------------------
    // Dashboard (root redirect)
    // -----------------------------------------------------------------------
    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [AnalyticsController::class, 'index'])->name('dashboard');

    // -----------------------------------------------------------------------
    // 2A. VEHICLES
    //   GET  /vehicles              → index    vehicles.index
    //   GET  /vehicles/create       → create   vehicles.create
    //   POST /vehicles              → store    vehicles.store
    //   GET  /vehicles/{v}          → show     vehicles.show
    //   GET  /vehicles/{v}/edit     → edit     vehicles.edit
    //   PUT  /vehicles/{v}          → update   vehicles.update
    //   DEL  /vehicles/{v}          → destroy  vehicles.destroy
    // -----------------------------------------------------------------------
    Route::resource('vehicles', VehicleController::class);

    // -----------------------------------------------------------------------
    // 2B. DRIVERS
    // -----------------------------------------------------------------------
    Route::resource('drivers', DriverController::class);

    // -----------------------------------------------------------------------
    // 2C. TRIPS
    // -----------------------------------------------------------------------
    // Standard list & detail
    Route::get('/trips',              [TripController::class, 'index'])->name('trips.index');
    Route::get('/trips/{trip}',       [TripController::class, 'show'])->name('trips.show');

    // Dispatch flow
    Route::get('/trips/dispatch',     [TripController::class, 'dispatchForm'])->name('trips.dispatch');
    Route::post('/trips/dispatch',    [TripController::class, 'storeDispatch'])->name('trips.store-dispatch');

    // Status mutation
    Route::patch('/trips/{trip}/status', [TripController::class, 'updateStatus'])->name('trips.update-status');
    Route::patch('/trips/{trip}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');

    // -----------------------------------------------------------------------
    // 2D. MAINTENANCE (Work Orders)
    // -----------------------------------------------------------------------
    Route::resource('maintenance', MaintenanceController::class);

    // Additional action routes for work order lifecycle transitions
    Route::patch('/maintenance/{workOrder}/approve',  [MaintenanceController::class, 'approve'])->name('maintenance.approve');
    Route::patch('/maintenance/{workOrder}/complete', [MaintenanceController::class, 'complete'])->name('maintenance.complete');

    // -----------------------------------------------------------------------
    // 2E. FUEL LOGS
    // -----------------------------------------------------------------------
    Route::get('/fuel-logs',              [FuelLogController::class, 'index'])->name('fuel-logs.index');
    Route::get('/fuel-logs/create',       [FuelLogController::class, 'create'])->name('fuel-logs.create');
    Route::post('/fuel-logs',             [FuelLogController::class, 'store'])->name('fuel-logs.store');
    Route::get('/fuel-logs/{fuelLog}',    [FuelLogController::class, 'show'])->name('fuel-logs.show');

    // -----------------------------------------------------------------------
    // 2F. ANALYTICS REPORTS
    // -----------------------------------------------------------------------
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('/',                   [AnalyticsController::class, 'index'])->name('index');
        Route::get('/cost-per-km',        [AnalyticsController::class, 'costPerKm'])->name('cost-per-km');
        Route::get('/fuel-efficiency',    [AnalyticsController::class, 'fuelEfficiency'])->name('fuel-efficiency');
        Route::get('/expiry-alerts',      [AnalyticsController::class, 'expiryAlerts'])->name('expiry-alerts');
        Route::get('/department-costs',   [AnalyticsController::class, 'departmentCosts'])->name('department-costs');
    });

    // -----------------------------------------------------------------------
    // 2G. AUDIT LOGS (read-only; restricted by Gate in controller)
    // -----------------------------------------------------------------------
    Route::get('/audit-logs',             [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/{auditLog}',  [AuditLogController::class, 'show'])->name('audit-logs.show');

});

