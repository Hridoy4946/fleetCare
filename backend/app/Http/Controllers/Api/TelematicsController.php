<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TelematicsEvent;
use App\Models\Vehicle;
use App\Services\TelematicsFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TelematicsController extends Controller
{
    private function authorizeFeed(Request $request): void
    {
        $token = (string) config('fleetcare.telematics_token');
        abort_if($token === '', 503, 'Telematics feed is not configured.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401, 'Invalid telematics token.');
    }

    public function ping(Request $request, TelematicsFeedService $feed): JsonResponse
    {
        $this->authorizeFeed($request);
        $input = $request->all();
        $payload = array_key_exists('events', $input) ? $input : ['events' => [$input]];
        $validated = Validator::make($payload, [
            'events' => 'required|array|list|min:1|max:100',
            'events.*' => 'required|array:vehicle_id,event_id,recorded_at,latitude,longitude,speed_kmh,fuel_percentage,event_type,severity,g_force',
            'events.*.vehicle_id' => 'required|string|max:100',
            'events.*.event_id' => 'nullable|string|max:100',
            'events.*.recorded_at' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'events.*.latitude' => 'required|numeric|between:-90,90',
            'events.*.longitude' => 'required|numeric|between:-180,180',
            'events.*.speed_kmh' => 'nullable|numeric|between:0,400',
            'events.*.fuel_percentage' => 'nullable|numeric|between:0,100',
            'events.*.event_type' => ['nullable', Rule::in(TelematicsEvent::TYPES)],
            'events.*.severity' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'events.*.g_force' => 'nullable|numeric|between:-20,20',
        ])->validate();

        return response()->json($feed->ingest($validated['events']));
    }

    public function track(Request $request, string $vehicleId): JsonResponse
    {
        $this->authorizeFeed($request);
        Vehicle::findOrFail($vehicleId);
        $options = $request->validate([
            'trip_id' => 'nullable|string|max:100',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $query = TelematicsEvent::where('vehicle_id', $vehicleId);
        if (! empty($options['trip_id'])) {
            $query->where('trip_id', $options['trip_id']);
        }
        $positions = $query->orderByDesc('recorded_at')->limit((int) ($options['limit'] ?? 100))
            ->get()->reverse()->values()->map->toFeedPayload();

        return response()->json(['vehicle_id' => $vehicleId, 'waypoints' => $positions]);
    }

    public function live(Request $request, string $vehicleId): JsonResponse
    {
        $this->authorizeFeed($request);
        Vehicle::findOrFail($vehicleId);
        $latest = TelematicsEvent::where('vehicle_id', $vehicleId)->orderByDesc('recorded_at')->first();

        return response()->json([
            'vehicle_id' => $vehicleId,
            'status' => match (true) {
                $latest === null => 'no_signal',
                $latest->recorded_at->lt(now()->subMinutes(2)) => 'stale',
                default => 'online',
            },
            'latest' => $latest?->toFeedPayload(),
        ]);
    }
}
