
<?php

// Temporarily disabled: Telematics feature is not yet integrated.
// use App\Http\Controllers\Api\TelematicsController;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FleetCare — API Routes (Internal Telematics & Data Feeds)
|--------------------------------------------------------------------------
|
| These routes are prefixed /api automatically by Bootstrap/app.php.
| They return JSON — no Blade views.
|
| Protected by Sanctum token auth or a shared device API key (configurable
| via the api_auth middleware defined in app/Http/Middleware).
|
*/

// ===========================================================================
// 1. AUTHENTICATED USER INFO (Sanctum)
// ===========================================================================

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// ===========================================================================
// 2. TELEMATICS DATA FEED
//    Temporarily disabled until TelematicsController is integrated.
//
//    Used by on-vehicle GPS / IoT devices to push telemetry.
//    Auth: device API key passed as Bearer token in Authorization header.
// ===========================================================================

// Route::prefix('telematics')->name('api.telematics.')->middleware('auth:sanctum')->group(function () {

//     /**
//      * POST /api/telematics/ping
//      * Receive a live location + speed ping from a vehicle device.
//      * Body: { device_id, lat, lng, speed_kmh, fuel_level_pct, timestamp }
//      */
//     Route::post('/ping', [TelematicsController::class, 'ping'])->name('ping');

//     /**
//      * GET /api/telematics/{vehicleId}/track
//      * Return the latest N telemetry records for a vehicle (for map display).
//      */
//     Route::get('/{vehicleId}/track', [TelematicsController::class, 'track'])->name('track');

//     /**
//      * GET /api/telematics/{vehicleId}/live
//      * Return the single most-recent telemetry point for a vehicle.
//      */
//     Route::get('/{vehicleId}/live', [TelematicsController::class, 'live'])->name('live');

// });

// ===========================================================================
// 3. INTERNAL JSON ENDPOINTS (consumed by frontend JS on Blade pages)
// ===========================================================================

Route::middleware('auth:sanctum')->prefix('v1')->name('api.v1.')->group(function () {

    /**
     * GET /api/v1/vehicles          — paginated vehicle list (JSON)
     * GET /api/v1/vehicles/{id}     — single vehicle JSON
     */
    Route::get('/vehicles', [\App\Http\Controllers\Api\VehicleApiController::class, 'index'])->name('vehicles.index');
    Route::get('/vehicles/{id}', [\App\Http\Controllers\Api\VehicleApiController::class, 'show'])->name('vehicles.show');

    /**
     * GET /api/v1/trips/active      — all active (In Progress) trips JSON
     */
    Route::get('/trips/active', [\App\Http\Controllers\Api\TripApiController::class, 'active'])->name('trips.active');

    /**
     * GET /api/v1/analytics/kpis    — dashboard KPI numbers (for AJAX refresh)
     */
    Route::get('/analytics/kpis', [\App\Http\Controllers\Api\AnalyticsApiController::class, 'kpis'])->name('analytics.kpis');

});
