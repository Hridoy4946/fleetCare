<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\DriverController;
use App\Http\Controllers\DriverDocumentController;
use App\Http\Controllers\DriverShiftController;
use App\Http\Controllers\FuelLogController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\SparePartController;
use App\Http\Controllers\TireController;
use App\Http\Controllers\MaintenanceAlertController;
use App\Http\Controllers\ClientBookingController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InsurancePolicyController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Models\User;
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
    Route::get('/signup',  [\App\Http\Controllers\Auth\SignupController::class, 'create'])->name('signup');
    Route::post('/signup', [\App\Http\Controllers\Auth\SignupController::class, 'store'])->middleware('throttle:6,1')->name('signup.store');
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
    // Drivers have no fleet-wide dashboard; send them to their trips.
    Route::get('/', fn () => redirect()->route(match (auth()->user()->role) {
        User::ROLE_DRIVER  => 'trips.index',
        User::ROLE_FINANCE => 'analytics.cost-per-km',
        default            => 'dashboard',
    }));
    // Fleet-wide figures (costs, other drivers' expiry dates) are staff-only.
    Route::get('/dashboard', [AnalyticsController::class, 'index'])->middleware('fleet.operations')->name('dashboard');

    // User Account Details / Profile (accessible to all authenticated roles)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // In-app notification bell clear / restore (per-user, accessible to all authenticated roles)
    Route::post('/notifications/clear', [NotificationController::class, 'clear'])->name('notifications.clear');
    Route::post('/notifications/restore', [NotificationController::class, 'restore'])->name('notifications.restore');

    // Sprint 4 — Read-only, role-aware RAG Assistant (RBAC filtering enforced inside AssistantContextService)
    Route::post('/assistant/chat', [\App\Http\Controllers\AssistantController::class, 'chat'])
        ->withoutMiddleware(\App\Http\Middleware\RestrictClientPortal::class)
        ->middleware('throttle:20,1')
        ->name('assistant.chat');

    // -----------------------------------------------------------------------
    // 2A. VEHICLES
    //   GET  /vehicles              → index    vehicles.index
    //   GET  /vehicles/create       → create   vehicles.create
    //   POST /vehicles              → store    vehicles.store
    //   GET  /vehicles/{v}          → show     vehicles.show
    //   GET  /vehicles/{v}/edit     → edit     vehicles.edit
    //   PUT  /vehicles/{v}          → update   vehicles.update
    //   DEL  /vehicles/{v}          → destroy  vehicles.destroy
    // Feature 1: Fleet Vehicle Lifecycle & Registration Management
    //   PATCH /vehicles/{v}/state  → transitionState  vehicles.state
    // -----------------------------------------------------------------------
    Route::middleware('fleet.operations')->group(function () {
        Route::patch('/vehicles/{vehicle}/state', [VehicleController::class, 'transitionState'])->name('vehicles.state');
        Route::resource('vehicles', VehicleController::class)->withTrashed(['show']);

        // -----------------------------------------------------------------------
        // 2B. DRIVERS — Feature 2: Driver License & Compliance Document Vault
        // -----------------------------------------------------------------------
        Route::post('/drivers/{driver}/documents', [DriverDocumentController::class, 'store'])->name('drivers.documents.store');
        Route::get('/drivers/{driver}/documents/{document}/download', [DriverDocumentController::class, 'download'])->name('drivers.documents.download')->withTrashed();
        Route::delete('/drivers/{driver}/documents/{document}', [DriverDocumentController::class, 'destroy'])->name('drivers.documents.destroy');
        Route::resource('drivers', DriverController::class)->withTrashed(['show']);
    });

    // Feature 6 — authenticated internal client booking portal and manager review queue
    Route::get('/bookings', [ClientBookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/create', [ClientBookingController::class, 'create'])->name('bookings.create');
    Route::post('/bookings', [ClientBookingController::class, 'store'])->name('bookings.store');
    Route::get('/bookings/{booking}', [ClientBookingController::class, 'show'])->name('bookings.show');
    Route::patch('/bookings/{booking}/approve', [ClientBookingController::class, 'approve'])->name('bookings.approve');
    Route::patch('/bookings/{booking}/reject', [ClientBookingController::class, 'reject'])->name('bookings.reject');
    Route::patch('/bookings/{booking}/cancel', [ClientBookingController::class, 'cancel'])->name('bookings.cancel');

    // -----------------------------------------------------------------------
    // 2C. TRIPS
    // -----------------------------------------------------------------------
    // Standard list & detail
    Route::get('/trips',              [TripController::class, 'index'])->name('trips.index');

    // Dispatch flow
    Route::get('/trips/dispatch',     [TripController::class, 'dispatchForm'])->name('trips.dispatch');
    Route::post('/trips/dispatch',    [TripController::class, 'storeDispatch'])->name('trips.store-dispatch');
    Route::get('/trips/{trip}',       [TripController::class, 'show'])->name('trips.show');
    Route::get('/trips/{trip}/telematics', [TripController::class, 'telematics'])->name('trips.telematics');
    Route::post('/trips/{trip}/telematics/simulate', [TripController::class, 'simulateTelematics'])
        ->name('trips.telematics.simulate');

    Route::get('/driver-shifts', [DriverShiftController::class, 'index'])->name('driver-shifts.index');
    Route::post('/driver-shifts', [DriverShiftController::class, 'store'])->name('driver-shifts.store');
    Route::patch('/driver-shifts/{shift}/attendance', [DriverShiftController::class, 'attendance'])->name('driver-shifts.attendance');
    Route::patch('/driver-shifts/{shift}/cancel', [DriverShiftController::class, 'cancel'])->name('driver-shifts.cancel');

    // Status mutation
    Route::patch('/trips/{trip}/status', [TripController::class, 'updateStatus'])->name('trips.update-status');
    Route::patch('/trips/{trip}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');

    // -----------------------------------------------------------------------
    // 2D. MAINTENANCE (Work Orders)
    // -----------------------------------------------------------------------
    Route::patch('/maintenance/{workOrder}/reject', [MaintenanceController::class, 'reject'])->name('maintenance.reject')->middleware('fleet.operations');

    // Maintenance (Work Orders)
    Route::resource('maintenance', MaintenanceController::class)->only(['index', 'create', 'store', 'show'])->middleware('fleet.operations');
    Route::patch('/maintenance/{workOrder}/approve',  [MaintenanceController::class, 'approve'])->name('maintenance.approve')->middleware('fleet.operations');
    Route::patch('/maintenance/{workOrder}/assign-vendor', [MaintenanceController::class, 'assignVendor'])
        ->name('maintenance.assign-vendor')->middleware('fleet.operations');
    Route::patch('/maintenance/{workOrder}/start', [MaintenanceController::class, 'startRepair'])
        ->name('maintenance.start')->middleware('fleet.operations');
    Route::patch('/maintenance/{workOrder}/close', [MaintenanceController::class, 'closeOrder'])
        ->name('maintenance.close')->middleware('fleet.operations');

    Route::patch('/maintenance/{workOrder}/complete', [MaintenanceController::class, 'complete'])->name('maintenance.complete')->middleware('fleet.operations');
    Route::post('/maintenance/{workOrder}/parts', [MaintenanceController::class, 'issuePart'])
        ->name('maintenance.parts.issue')->middleware('fleet.operations');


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
    Route::prefix('analytics')->name('analytics.')->middleware('fleet.operations')->group(function () {
        Route::get('/',                   [AnalyticsController::class, 'index'])->name('index');
        Route::get('/cost-per-km',        [AnalyticsController::class, 'costPerKm'])->name('cost-per-km');
        Route::get('/fuel-efficiency',    [AnalyticsController::class, 'fuelEfficiency'])->name('fuel-efficiency');
        Route::get('/expiry-alerts',      [AnalyticsController::class, 'expiryAlerts'])->name('expiry-alerts');
        Route::get('/department-costs',   [AnalyticsController::class, 'departmentCosts'])->name('department-costs');
    });

    // -----------------------------------------------------------------------
    // 2G. AUDIT LOGS (read-only + export; restricted by AuditLogger in controller)
    // -----------------------------------------------------------------------
    Route::get('/audit-logs',             [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export',      [AuditLogController::class, 'export'])->name('audit-logs.export');
    Route::get('/audit-logs/{auditLog}',  [AuditLogController::class, 'show'])->name('audit-logs.show');

});


// Feature 14: authorized waybill PDF downloads.
Route::middleware('auth')->group(function () {
    Route::get('/trips/{trip}/waybill', [\App\Http\Controllers\WaybillController::class, 'download'])->name('trips.waybill.download');
});

// Member 4 (Motiur): Features 7, 8, 13, 16, 17 live in routes/motiur.php
if (file_exists(__DIR__.'/motiur.php')) require __DIR__.'/motiur.php';


Route::middleware('auth')->group(function () {
    Route::get('/vendors', [
        \App\Http\Controllers\VendorController::class, 'index',
    ])->name('vendors.index')->middleware('fleet.operations');

    Route::post('/vendors', [
        \App\Http\Controllers\VendorController::class, 'store',
    ])->name('vendors.store')->middleware('fleet.operations');

    Route::put('/vendors/{vendor}', [
        \App\Http\Controllers\VendorController::class, 'update',
    ])->name('vendors.update')->middleware('fleet.operations');
});

Route::middleware('auth')->group(function () {
    Route::get('/inventory', [
        \App\Http\Controllers\SparePartController::class, 'index',
    ])->name('inventory.index')->middleware('fleet.operations');

    Route::post('/inventory', [
        \App\Http\Controllers\SparePartController::class, 'store',
    ])->name('inventory.store')->middleware('fleet.operations');

    Route::post('/inventory/{part}/receive', [
        \App\Http\Controllers\SparePartController::class, 'receive',
    ])->name('inventory.receive')->middleware('fleet.operations');
});

Route::middleware(['auth', 'fleet.operations'])->group(function () {
    Route::get('/maintenance-alerts', [\App\Http\Controllers\MaintenanceAlertController::class, 'index'])->name('maintenance-alerts.index');
    Route::put('/maintenance-alerts/{vehicle}', [\App\Http\Controllers\MaintenanceAlertController::class, 'schedule'])->name('maintenance-alerts.schedule');
    Route::get('/tires', [\App\Http\Controllers\TireController::class, 'index'])->name('tires.index');
    Route::post('/tires', [\App\Http\Controllers\TireController::class, 'store'])->name('tires.store');
    Route::post('/tires/{tire}/events', [\App\Http\Controllers\TireController::class, 'change'])->name('tires.change');
    Route::get('/vendors/{vendor}', [\App\Http\Controllers\VendorController::class, 'show'])->name('vendors.show');
    Route::get('/inventory-ledger', [\App\Http\Controllers\SparePartController::class, 'ledger'])->name('inventory.ledger');
    Route::get('/inventory-reorder', [\App\Http\Controllers\SparePartController::class, 'reorder'])->name('inventory.reorder');
    Route::put('/inventory/{part}', [\App\Http\Controllers\SparePartController::class, 'update'])->name('inventory.update');
});

Route::get('/parts', fn () => redirect()->route('inventory.index'))->middleware(['auth', 'fleet.operations'])->name('parts.index');

// ===========================================================================
// Feature 19 — Bulk Asset & Fleet Data Import Processor
// ===========================================================================
Route::middleware(['auth', 'fleet.operations'])->prefix('imports')->name('imports.')->group(function () {
    Route::get('/',          [ImportController::class, 'index'])->name('index');
    Route::post('/',         [ImportController::class, 'store'])->name('store');
    Route::get('/template',  [ImportController::class, 'template'])->name('template');
});

// ===========================================================================
// Feature 15 — Insurance Policy & Expiry Notification Pipeline
// ===========================================================================
Route::middleware(['auth', 'fleet.operations'])->prefix('insurance')->name('insurance.')->group(function () {
    // READ routes — accessible to authenticated staff (super_admin/finance read-only via fleet.operations)
    Route::get('/',          [InsurancePolicyController::class, 'index'])->name('index');
    Route::get('/create',    [InsurancePolicyController::class, 'create'])->name('create');
    Route::get('/{policy}',  [InsurancePolicyController::class, 'show'])->name('show');

    // WRITE routes — fleet.operations middleware (fleet_manager, maintenance_staff, manager, admin)
    Route::post('/',                      [InsurancePolicyController::class, 'store'])->name('store');
    Route::get('/{policy}/edit',          [InsurancePolicyController::class, 'edit'])->name('edit');
    Route::put('/{policy}',               [InsurancePolicyController::class, 'update'])->name('update');
    Route::delete('/{policy}',            [InsurancePolicyController::class, 'destroy'])->name('destroy');
    Route::get('/{policy}/renew',         [InsurancePolicyController::class, 'renewForm'])->name('renew.form');
    Route::post('/{policy}/renew',        [InsurancePolicyController::class, 'renew'])->name('renew');
});

// Sign-up approvals: Super Admin only (checked in the controller).
Route::middleware('auth')->prefix('signup-requests')->name('signup-requests.')->group(function () {
    Route::get('/', [\App\Http\Controllers\SignupRequestController::class, 'index'])->name('index');
    Route::patch('/{signupRequest}/approve', [\App\Http\Controllers\SignupRequestController::class, 'approve'])->name('approve');
    Route::patch('/{signupRequest}/reject', [\App\Http\Controllers\SignupRequestController::class, 'reject'])->name('reject');
});
