<?php

use App\Http\Controllers\Api\TelematicsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| FleetCare — Internal Telematics & Device API Routes
|--------------------------------------------------------------------------
*/

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// On-vehicle telematics feed
Route::prefix('telematics')->name('api.telematics.')->group(function () {
    Route::post('/ping', [TelematicsController::class, 'ping'])->name('ping');
    Route::get('/{vehicleId}/track', [TelematicsController::class, 'track'])->name('track');
    Route::get('/{vehicleId}/live',  [TelematicsController::class, 'live'])->name('live');
});

