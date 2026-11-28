<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelematicsController extends Controller
{
    public function ping(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vehicle_id'      => 'required|string',
            'latitude'        => 'required|numeric',
            'longitude'       => 'required|numeric',
            'speed_kmh'       => 'nullable|numeric',
            'fuel_percentage' => 'nullable|numeric',
        ]);

        $vehicle = Vehicle::find($validated['vehicle_id']);
        if (! $vehicle) {
            return response()->json(['error' => 'Vehicle not found'], 404);
        }

        return response()->json(['status' => 'acknowledged', 'timestamp' => now()->toIso8601String()]);
    }

    public function track(string $vehicleId): JsonResponse
    {
        return response()->json(['vehicle_id' => $vehicleId, 'waypoints' => []]);
    }

    public function live(string $vehicleId): JsonResponse
    {
        return response()->json(['vehicle_id' => $vehicleId, 'status' => 'online']);
    }
}

