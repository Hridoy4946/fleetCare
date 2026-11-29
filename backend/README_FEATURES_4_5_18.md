# FleetCare features 4, 5, and 18

From the project root, run with the existing FleetCare MongoDB replica set.

```bash
composer install
php artisan migrate
php artisan serve
```

If this is a fresh setup, copy `.env.example` to `.env`, configure MongoDB, and run `php artisan key:generate` before starting the application. Keep an existing local `.env` when applying these changes to your checkout.

## Feature 4 · Live GPS feed

1. Enter a recognizable **Origin** when you dispatch the trip. For example, enter **Gulshan** or **Gulshan 2, Dhaka, Bangladesh**.
2. Open the trip, set it to **In Progress**, then select **Start GPS demo**. FleetCare looks up the saved origin, displays the match, and centers the first marker there. If the lookup finds no match or cannot connect, the demo displays an error.
3. The marker moves every 2.5 seconds at a closer map zoom. About 15 seconds in, the simulator generates **Harsh braking** at **12 km/h**, then recovers through **24 km/h**, **31 km/h**, and normal speed.
4. Select **Stop GPS demo**. The **Safety events** list comes from the trip's saved telemetry and stays available after refreshing.

The first point comes from the address lookup. Later movement follows a short simulated heading from that point, without calculating a road route to the destination. The default Photon lookup is scoped to Bangladesh and caches successful address searches for seven days. It needs internet access. You can set `FLEETCARE_GEOCODING_URL` to use another Photon endpoint and `FLEETCARE_GEOCODING_COUNTRY` to change the country filter. The public Photon endpoint has no guaranteed availability.

The browser demo uses the manager's login. It is enabled by default in a local environment. Set `FLEETCARE_TELEMATICS_SIMULATOR=true` explicitly to enable it in another demo environment, or set it to `false` to disable it. Clear cached configuration after changing the setting.

For device-feed integration, set a private `FLEETCARE_TELEMATICS_TOKEN` in `.env`. The device API uses this separate token.

`POST /api/telematics/ping` accepts one event or an `events` array of up to 100. Send `Authorization: Bearer <token>` and `Accept: application/json`. Each event needs `vehicle_id`, ISO 8601 `recorded_at`, `latitude`, and `longitude`. Send a stable `event_id` for each reading if the sender has one. Otherwise, FleetCare deduplicates identical vehicle, timestamp, and event type keys. Optional fields include `event_type`, `speed_kmh`, `fuel_percentage`, `severity`, and `g_force`.

`GET /api/telematics/{vehicleId}/live` returns the last reading and signal status. `GET /api/telematics/{vehicleId}/track` returns recent readings in time order and accepts `trip_id` and `limit`. Both endpoints require the feed token. The trip details page uses its own authenticated, trip-scoped endpoint.

## Feature 5 · Trip dispatch

Sign in as a fleet manager, open **Dispatch Dashboard**, and select **Dispatch new trip**. Choose a vehicle and driver, fill in the route, and enter the planned departure and arrival. You can also dispatch from an approved client booking. The dashboard filters trips by status and departure date.

An active assignment, maintenance, expired insurance, and driver compliance problems can block dispatch. A rejected assignment does not create a trip. Existing booking tracking follows the linked trip as before.

## Feature 18 · Driver shifts and attendance

Open **Driver Shifts** to schedule duty and rest periods. An overlapping shift or trip blocks the save. Dispatch checks the driver's schedule and enforces a minimum gap between trips.

The minimum gap defaults to 480 minutes. To change it, set `FLEETCARE_MINIMUM_DRIVER_REST_MINUTES` in `.env` and clear cached configuration. Drivers can check in during their own duty window and check out when finished. Time worked beyond the scheduled end is recorded in minutes.

## Verification

```bash
php backend/tests/dispatch_gps_shifts.php
```

The script runs against an isolated temporary database on your configured replica set. It tests dispatch rules, the existing booking assignment path, GPS validation and deduplication, and driver scheduling and attendance.
