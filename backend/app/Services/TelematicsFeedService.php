<?php

namespace App\Services;

use App\Models\TelematicsEvent;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;
use MongoDB\BSON\UTCDateTime;

class TelematicsFeedService
{
    public const DEMO_INTERVAL_MS = 2500;
    public const DEMO_MAX_STEP = 720;

    /** Resolve all vehicles before any write and perform a single bulk upsert. */
    public function ingest(array $events, ?Trip $demoTrip = null): array
    {
        $vehicleIds = array_values(array_unique(array_column($events, 'vehicle_id')));
        $vehicles = Vehicle::whereIn('_id', $vehicleIds)->get()->keyBy(fn (Vehicle $v) => (string) $v->getKey());
        foreach ($vehicleIds as $id) {
            abort_unless($vehicles->has($id), 404, 'Vehicle not found: '.$id);
        }

        $activeTrips = Trip::whereIn('vehicle_id', $vehicleIds)
            ->where('status', Trip::STATUS_IN_PROGRESS)
            ->when($demoTrip, fn ($query) => $query->whereKey($demoTrip->getKey()))
            ->orderByDesc('actual_start_time')
            ->orderByDesc('scheduled_time')
            ->get()
            ->groupBy('vehicle_id');

        $operations = [];
        $receivedAt = new UTCDateTime(now());
        foreach ($events as $event) {
            $vehicle = $vehicles->get($event['vehicle_id']);
            $recordedAt = Carbon::parse($event['recorded_at']);
            $type = $event['event_type'] ?? 'position';
            $identity = isset($event['event_id'])
                ? 'device-event:'.$event['event_id']
                : 'time-type:'.$recordedAt->copy()->utc()->format('U.u').':'.$type;
            $key = 'gps:'.hash('sha256', $event['vehicle_id'].'|'.$identity);
            if (isset($operations[$key])) {
                continue;
            }

            $trip = $activeTrips->get($event['vehicle_id'])?->first(function (Trip $candidate) use ($recordedAt) {
                $start = $candidate->actual_start_time ?? $candidate->scheduled_time;

                return $start !== null && $recordedAt->gte($start);
            });

            abort_if($demoTrip && ! $trip, 409, 'Start the trip before sending demo readings.');

            $document = [
                'source' => $demoTrip ? 'browser_demo' : 'device',
                'vehicle_id' => $event['vehicle_id'],
                'trip_id' => $trip ? (string) $trip->getKey() : null,
                'driver_id' => $trip?->driver_id,
                'device_id' => $vehicle->telematics_device_id,
                'source_event_id' => $event['event_id'] ?? null,
                'event_type' => $type,
                'severity' => $event['severity'] ?? ($type === 'harsh_braking' ? 'medium' : null),
                'recorded_at' => new UTCDateTime($recordedAt),
                'latitude' => (float) $event['latitude'],
                'longitude' => (float) $event['longitude'],
                'speed_kmh' => isset($event['speed_kmh']) ? (float) $event['speed_kmh'] : null,
                'fuel_percentage' => isset($event['fuel_percentage']) ? (float) $event['fuel_percentage'] : null,
                'g_force' => isset($event['g_force']) ? (float) $event['g_force'] : null,
                'created_at' => $receivedAt,
            ];
            $operations[$key] = ['updateOne' => [['_id' => $key], ['$setOnInsert' => $document], ['upsert' => true]]];
        }

        $result = DB::connection('mongodb')->getMongoDB()->selectCollection('telematics_events')
            ->bulkWrite(array_values($operations), ['ordered' => false]);

        return [
            'accepted' => $result->getUpsertedCount(),
            'duplicates' => count($events) - $result->getUpsertedCount(),
        ];
    }

    /** Generate a demo reading using the trip's saved dispatch address as its start. */
    public function simulate(Trip $trip, int $step): array
    {
        $origin = $this->resolveDemoOrigin($trip);
        $phase = $step % 24;
        $braking = $phase === 6;
        $speed = $this->demoSpeed($step);

        $meters = 0.0;
        for ($sample = 0; $sample < $step; $sample++) {
            $averageKmh = ($this->demoSpeed($sample) + $this->demoSpeed($sample + 1)) / 2;
            $meters += $averageKmh / 3.6 * (self::DEMO_INTERVAL_MS / 1000);
        }

        // A fixed northeast heading for the demo. This does not compute road directions.
        $latitude = min(90, $origin['latitude'] + $meters * 0.866 / 111320);
        $longitude = $origin['longitude'] + $meters * 0.5 / (111320 * max(0.01, cos(deg2rad($latitude))));

        $this->ingest([[
            'vehicle_id' => (string) $trip->vehicle_id,
            'event_id' => (string) Str::uuid(),
            'recorded_at' => now()->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'latitude' => $latitude,
            'longitude' => $longitude > 180 ? $longitude - 360 : $longitude,
            'speed_kmh' => $speed,
            'event_type' => $braking ? 'harsh_braking' : 'position',
            'g_force' => $braking ? -0.55 : null,
        ]], $trip);

        return $origin;
    }

    private function demoSpeed(int $step): int
    {
        return match (intdiv($step % 24, 2)) {
            3 => 12,
            4 => 24,
            5 => 31,
            default => 34 + (intdiv($step, 2) % 8),
        };
    }

    private function resolveDemoOrigin(Trip $trip): array
    {
        $address = trim((string) ($trip->route_details['origin'] ?? ''));
        abort_if($address === '', 422, 'This trip has no dispatch origin.');

        $endpoint = config('fleetcare.telematics_geocoding_url');
        abort_if(! $endpoint, 503, 'Address lookup is not configured.');
        $country = config('fleetcare.telematics_geocoding_country');
        $cacheKey = 'fleetcare:gps-origin:'.hash('sha256', $endpoint.'|'.$country.'|'.mb_strtolower($address));

        return Cache::store('file')->remember($cacheKey, now()->addDays(7), function () use ($address, $endpoint, $country): array {
            $params = ['q' => $address, 'limit' => 1];
            if ($country) {
                $params['countrycode'] = $country;
            }

            try {
                $response = Http::acceptJson()->withUserAgent('FleetCare-GPS-Demo/1.0')
                    ->connectTimeout(3)->timeout(6)->get($endpoint, $params);
            } catch (ConnectionException) {
                abort(503, 'Address lookup is unavailable. Check your internet connection.');
            }

            abort_unless($response->successful(), 503, 'Address lookup is temporarily unavailable.');
            $result = $response->json('features.0');
            $coordinates = data_get($result, 'geometry.coordinates', []);
            [$longitude, $latitude] = is_array($coordinates) ? array_pad($coordinates, 2, null) : [null, null];
            abort_unless(
                data_get($result, 'geometry.type') === 'Point' && is_numeric($latitude) && is_numeric($longitude)
                    && abs((float) $latitude) < 90 && abs((float) $longitude) <= 180,
                422,
                'Dispatch origin was not found. Use a recognizable address with its city.'
            );

            $parts = array_unique(array_filter([
                data_get($result, 'properties.name'),
                data_get($result, 'properties.district'),
                data_get($result, 'properties.city'),
            ], fn ($value) => is_string($value) && $value !== ''));

            return [
                'latitude' => (float) $latitude,
                'longitude' => (float) $longitude,
                'label' => $parts ? implode(', ', $parts) : $address,
            ];
        });
    }

    /** Keep safety events visible after normal readings replace them in the live feed. */
    public function safetyForTrip(Trip $trip): array
    {
        $events = TelematicsEvent::where('trip_id', (string) $trip->getKey())
            ->whereIn('event_type', ['harsh_braking', 'speeding', 'harsh_acceleration', 'sharp_cornering']);

        return [
            'total' => (clone $events)->count(),
            'recent' => $events->orderByDesc('recorded_at')->limit(5)
                ->get()->map->toFeedPayload()->values(),
        ];
    }

    /** @return Collection<int, TelematicsEvent> */
    public function recentForTrip(Trip $trip): Collection
    {
        return TelematicsEvent::where('trip_id', (string) $trip->getKey())
            ->orderByDesc('recorded_at')->limit(5)->get();
    }
}
