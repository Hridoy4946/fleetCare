<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\DriverDocumentController;
use App\Http\Controllers\FuelLogController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FleetCare — Web Routes (Monolithic Blade UI)
|--------------------------------------------------------------------------
*/

// Authentication (Public)
Route::middleware('guest')->group(function () {
    Route::get('/login',  [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Authenticated Application Routes
Route::middleware(['auth'])->group(function () {

    Route::get('/', fn () => redirect()->route('dashboard'));
    Route::get('/dashboard', [AnalyticsController::class, 'index'])->name('dashboard');

    // -----------------------------------------------------------------------
    // Feature 1: Fleet Vehicle Lifecycle & Registration Management
    // -----------------------------------------------------------------------
    Route::patch('/vehicles/{vehicle}/state', [VehicleController::class, 'transitionState'])->name('vehicles.state');
    Route::resource('vehicles', VehicleController::class);

    // -----------------------------------------------------------------------
    // Feature 2: Driver License & Compliance Document Vault
    // -----------------------------------------------------------------------
    Route::post('/drivers/{driver}/documents', [DriverDocumentController::class, 'store'])->name('drivers.documents.store');
    Route::get('/drivers/{driver}/documents/{document}/download', [DriverDocumentController::class, 'download'])->name('drivers.documents.download');
    Route::delete('/drivers/{driver}/documents/{document}', [DriverDocumentController::class, 'destroy'])->name('drivers.documents.destroy');
    Route::resource('drivers', DriverController::class);

    // -----------------------------------------------------------------------
    // Trips & Dispatch
    // -----------------------------------------------------------------------
    Route::get('/trips',                 [TripController::class, 'index'])->name('trips.index');
    Route::get('/trips/{trip}',          [TripController::class, 'show'])->name('trips.show');
    Route::get('/trips/dispatch',        [TripController::class, 'dispatchForm'])->name('trips.dispatch');
    Route::post('/trips/dispatch',       [TripController::class, 'storeDispatch'])->name('trips.store-dispatch');
    Route::patch('/trips/{trip}/status', [TripController::class, 'updateStatus'])->name('trips.update-status');
    Route::patch('/trips/{trip}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');

    // Maintenance (Work Orders)
    Route::resource('maintenance', MaintenanceController::class);
    Route::patch('/maintenance/{workOrder}/approve',  [MaintenanceController::class, 'approve'])->name('maintenance.approve');
    Route::patch('/maintenance/{workOrder}/assign-vendor', [MaintenanceController::class, 'assignVendor'])
        ->name('maintenance.assign-vendor');
    Route::patch('/maintenance/{workOrder}/start', [MaintenanceController::class, 'startRepair'])
        ->name('maintenance.start');
    Route::patch('/maintenance/{workOrder}/close', [MaintenanceController::class, 'closeOrder'])
        ->name('maintenance.close');                
        
    Route::patch('/maintenance/{workOrder}/complete', [MaintenanceController::class, 'complete'])->name('maintenance.complete');
    Route::post('/maintenance/{workOrder}/parts', [MaintenanceController::class, 'issuePart'])
        ->name('maintenance.parts.issue');

    // Fuel Logs
    Route::resource('fuel-logs', FuelLogController::class)->except(['edit', 'update', 'destroy']);

    // Analytics Reports
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('/',                 [AnalyticsController::class, 'index'])->name('index');
        Route::get('/cost-per-km',      [AnalyticsController::class, 'costPerKm'])->name('cost-per-km');
        Route::get('/fuel-efficiency',  [AnalyticsController::class, 'fuelEfficiency'])->name('fuel-efficiency');
        Route::get('/expiry-alerts',    [AnalyticsController::class, 'expiryAlerts'])->name('expiry-alerts');
        Route::get('/department-costs', [AnalyticsController::class, 'departmentCosts'])->name('department-costs');
    });

    // Audit Trail
    Route::get('/audit-logs',            [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');

});

Route::middleware('auth')->group(function () {
    Route::get('/vendors', [
        \App\Http\Controllers\VendorController::class, 'index',
    ])->name('vendors.index');

    Route::post('/vendors', [
        \App\Http\Controllers\VendorController::class, 'store',
    ])->name('vendors.store');

    Route::put('/vendors/{vendor}', [
        \App\Http\Controllers\VendorController::class, 'update',
    ])->name('vendors.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/inventory', [
        \App\Http\Controllers\SparePartController::class, 'index',
    ])->name('inventory.index');

    Route::post('/inventory', [
        \App\Http\Controllers\SparePartController::class, 'store',
    ])->name('inventory.store');

    Route::post('/inventory/{part}/receive', [
        \App\Http\Controllers\SparePartController::class, 'receive',
    ])->name('inventory.receive');
});
