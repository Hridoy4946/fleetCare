<?php

use App\Models\ClientBooking;
use App\Models\Driver;
use App\Models\DriverShift;
use App\Models\TelematicsEvent;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Request as OutboundRequest;

require dirname(__DIR__, 2).'/vendor/autoload.php';
putenv('APP_ENV=testing');
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
$database = 'fleetcare_trip_test_'.bin2hex(random_bytes(6));
config([
    'database.connections.mongodb.database' => $database,
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'session.driver' => 'array',
    'fleetcare.telematics_token' => 'gps-fixture-token',
    'fleetcare.telematics_simulator' => true,
    'fleetcare.telematics_geocoding_url' => 'https://gps-test.example.test/'.$database,
    'fleetcare.telematics_geocoding_country' => 'BD',
    'fleetcare.minimum_driver_rest_minutes' => 480,
]);
DB::purge('mongodb');
$connection = DB::connection('mongodb');
$db = $connection->getMongoDB();
$kernel = $app->make(HttpKernel::class);

function check(bool $ok, string $label): void
{
    if (! $ok) {
        throw new RuntimeException('FAIL: '.$label);
    }
    echo "PASS: {$label}\n";
}

function callRoute(HttpKernel $kernel, string $method, string $path, array $payload = [], ?string $token = null, bool $json = true)
{
    $headers = ['HTTP_ACCEPT' => $json ? 'application/json' : 'text/html'];
    if ($token !== null) {
        $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
    }
    if ($json) {
        $headers['CONTENT_TYPE'] = 'application/json';
    }
    $request = Request::create($path, $method, $json ? [] : $payload, [], [], $headers, $json ? json_encode($payload, JSON_THROW_ON_ERROR) : null);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
}

$failed = false;
try {
    $hello = $db->command(['hello' => 1])->toArray()[0];
    check(! empty($hello->setName), 'test database is a replica set');
    foreach (glob(dirname(__DIR__).'/database/migrations/*create_*feed_indexes.php') as $path) {
        (require $path)->up();
    }
    (require dirname(__DIR__).'/database/migrations/2026_11_29_000002_create_driver_shift_schedule_indexes.php')->up();

    Carbon::setTestNow(now()->startOfMinute());
    $manager = User::create(['name' => 'Manager', 'email' => 'manager@example.test', 'role' => User::ROLE_FLEET_MANAGER, 'is_active' => true]);
    $driverUser = User::create(['name' => 'Driver A', 'email' => 'driver@example.test', 'role' => User::ROLE_DRIVER, 'is_active' => true]);
    $otherUser = User::create(['name' => 'Driver B', 'email' => 'other@example.test', 'role' => User::ROLE_DRIVER, 'is_active' => true]);
    $driver = Driver::create([
        'user_id' => (string) $driverUser->getKey(), 'first_name' => 'Driver', 'last_name' => 'A',
        'status' => Driver::STATUS_ACTIVE, 'license_number' => 'TEST-LICENSE',
        'license_expiry' => now()->addYear(), 'medical_clearance_expiry' => now()->addYear(),
    ]);
    $vehicles = [];
    foreach (['A', 'B', 'C'] as $number) {
        $vehicles[] = Vehicle::create([
            'plate_number' => 'TEST-'.$number,
            'lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE,
            'insurance_expiry' => now()->addYear(), 'registration_expiry' => now()->addYear(),
        ]);
    }
    [$firstVehicle, $secondVehicle, $thirdVehicle] = $vehicles;
    $vehicleId = (string) $firstVehicle->getKey();
    $secondId = (string) $secondVehicle->getKey();
    $driverId = (string) $driver->getKey();
    Auth::guard('web')->setUser($manager);

    $tripData = [
        'vehicle_id' => $vehicleId, 'driver_id' => $driverId,
        'scheduled_time' => now()->addHour()->toIso8601String(),
        'scheduled_end_time' => now()->addHours(2)->toIso8601String(),
        'purpose' => 'Test delivery', 'route_details' => ['origin' => 'Gulshan', 'destination' => 'Client'],
    ];
    $response = callRoute($kernel, 'POST', '/trips/dispatch', array_replace($tripData, ['scheduled_end_time' => $tripData['scheduled_time']]));
    check($response->getStatusCode() === 422 && Trip::count() === 0, 'invalid arrival is rejected');

    $driver->update(['license_expiry' => now()->subDay()]);
    $response = callRoute($kernel, 'POST', '/trips/dispatch', $tripData, json: false);
    check($response->getStatusCode() === 302 && Trip::count() === 0 && session('errors')->has('dispatch'), 'expired license blocks dispatch and reports a reason');
    $driver->update(['license_expiry' => now()->addYear()]);

    $firstVehicle->update(['lifecycle_state' => Vehicle::LIFECYCLE_IN_MAINTENANCE]);
    callRoute($kernel, 'POST', '/trips/dispatch', $tripData, json: false);
    check(Trip::count() === 0 && str_contains(session('errors')->first('dispatch'), 'Maintenance'), 'vehicle in maintenance blocks dispatch');
    $firstVehicle->update(['lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE, 'insurance_expiry' => now()->subDay()]);
    callRoute($kernel, 'POST', '/trips/dispatch', $tripData, json: false);
    check(Trip::count() === 0 && str_contains(session('errors')->first('dispatch'), 'insurance'), 'expired insurance blocks dispatch');
    $firstVehicle->update(['insurance_expiry' => now()->addYear()]);

    $response = callRoute($kernel, 'POST', '/trips/dispatch', $tripData, json: false);
    $trip = Trip::first();
    check($response->getStatusCode() === 302 && $trip?->scheduled_end_time !== null, 'dispatch creates a trip with a planned arrival');
    callRoute($kernel, 'POST', '/trips/dispatch', $tripData, json: false);
    check(Trip::count() === 1 && str_contains(session('errors')->first('dispatch'), 'already assigned'), 'active vehicle assignment blocks another dispatch');

    $otherTrip = array_replace($tripData, ['vehicle_id' => $secondId]);
    callRoute($kernel, 'POST', '/trips/dispatch', $otherTrip, json: false);
    check(Trip::count() === 1 && str_contains(session('errors')->first('dispatch'), 'during this time'), 'overlapping driver trip is blocked across vehicles');
    $otherTrip['scheduled_time'] = now()->addHours(3)->toIso8601String();
    $otherTrip['scheduled_end_time'] = now()->addHours(4)->toIso8601String();
    callRoute($kernel, 'POST', '/trips/dispatch', $otherTrip, json: false);
    check(Trip::count() === 1 && str_contains(session('errors')->first('dispatch'), '480 minutes'), 'minimum rest is enforced');

    $shiftData = [
        'driver_id' => $driverId, 'type' => DriverShift::DUTY,
        'starts_at' => now()->addHours(22)->toIso8601String(),
        'ends_at' => now()->addHours(24)->toIso8601String(),
    ];
    callRoute($kernel, 'POST', '/driver-shifts', array_replace($shiftData, [
        'starts_at' => $tripData['scheduled_time'], 'ends_at' => $tripData['scheduled_end_time'],
    ]), json: false);
    check(DriverShift::count() === 0 && session('errors')->has('shift'), 'scheduling a shift over a trip is blocked');
    callRoute($kernel, 'POST', '/driver-shifts', $shiftData, json: false);
    $shift = DriverShift::first();
    check($shift?->type === DriverShift::DUTY, 'manager can schedule a driver duty');
    callRoute($kernel, 'POST', '/driver-shifts', array_replace($shiftData, ['type' => DriverShift::REST]), json: false);
    check(DriverShift::count() === 1 && session('errors')->has('shift'), 'overlapping duty and rest periods are blocked');

    $otherTrip['scheduled_time'] = $shiftData['starts_at'];
    $otherTrip['scheduled_end_time'] = $shiftData['ends_at'];
    callRoute($kernel, 'POST', '/trips/dispatch', $otherTrip, json: false);
    check(Trip::count() === 1 && str_contains(session('errors')->first('dispatch'), 'Duty period'), 'dispatch cannot overlap a duty shift');

    $client = User::create(['name' => 'Client', 'email' => 'client@example.test', 'role' => User::ROLE_INTERNAL_CLIENT, 'is_active' => true]);
    $booking = ClientBooking::create([
        'client_id' => (string) $client->getKey(), 'status' => ClientBooking::STATUS_APPROVED,
        'pickup_location' => 'Booking depot', 'dropoff_location' => 'Booking destination', 'purpose' => 'Booked delivery',
        'requested_start' => now()->addHours(10), 'requested_end' => now()->addHours(12),
    ]);
    $bookingData = array_replace($tripData, [
        'vehicle_id' => (string) $thirdVehicle->getKey(), 'client_booking_id' => (string) $booking->getKey(),
        'scheduled_time' => now()->addHours(10)->toIso8601String(),
        'scheduled_end_time' => now()->addHours(11)->toIso8601String(),
    ]);
    callRoute($kernel, 'POST', '/trips/dispatch', $bookingData, json: false);
    $booking = $booking->fresh();
    $bookingTrip = Trip::find($booking->trip_id);
    check($booking->status === ClientBooking::STATUS_ASSIGNED && $bookingTrip?->route_details['origin'] === 'Booking depot',
        'booking assignment still links the trip and uses the approved client route');

    $dashboard = callRoute($kernel, 'GET', '/trips?status=Scheduled', json: false);
    check($dashboard->getStatusCode() === 200 && str_contains($dashboard->getContent(), 'Trip Dispatch Dashboard'), 'manager dashboard renders');
    $shiftsPage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check($shiftsPage->getStatusCode() === 200 && str_contains($shiftsPage->getContent(), 'Schedule duty or rest'), 'shift dashboard renders');
    check(! str_contains($shiftsPage->getContent(), 'name="action"'), 'manager has no check-in or checkout controls');
    $attendancePath = '/driver-shifts/'.$shift->getKey().'/attendance';
    check(callRoute($kernel, 'PATCH', $attendancePath, ['action' => 'check_in'])->getStatusCode() === 403,
        'manager cannot record driver attendance through the endpoint');

    Auth::guard('web')->setUser($driverUser);
    $futurePage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check($futurePage->getStatusCode() === 200 && str_contains($futurePage->getContent(), 'disabled')
        && str_contains($futurePage->getContent(), 'Opens '.$shift->starts_at->format('d M, H:i'))
        && str_contains($futurePage->getContent(), 'data-attendance-refresh-at="'.$shift->starts_at->timestamp.'"'),
        'future duty explains when check-in opens and refreshes when it starts');
    callRoute($kernel, 'PATCH', $attendancePath, ['action' => 'check_in'], json: false);
    check($shift->fresh()->checked_in_at === null && session('error') !== null, 'early check-in is rejected with a notice');
    Auth::guard('web')->setUser($manager);

    $simulatePath = '/trips/'.$trip->getKey().'/telematics/simulate';
    $demoSample = ['step' => 6];
    $scheduledPage = callRoute($kernel, 'GET', '/trips/'.$trip->getKey(), json: false);
    check(! str_contains($scheduledPage->getContent(), 'data-gps-toggle class='), 'GPS simulator controls require an in-progress trip');
    check(callRoute($kernel, 'POST', $simulatePath, $demoSample)->getStatusCode() === 409, 'scheduled trips reject demo readings');

    Carbon::setTestNow(now()->addHour());
    $tripId = (string) $trip->getKey();
    callRoute($kernel, 'PATCH', "/trips/{$tripId}/status", ['status' => Trip::STATUS_IN_PROGRESS], json: false);
    check($trip->fresh()->actual_start_time !== null && $trip->fresh()->status === Trip::STATUS_IN_PROGRESS, 'starting trip records actual departure');

    $gps = [
        'vehicle_id' => $vehicleId, 'recorded_at' => now()->toIso8601String(),
        'latitude' => 23.81, 'longitude' => 90.42, 'speed_kmh' => 41, 'event_id' => 'ping-1',
    ];
    $url = '/api/telematics/ping';
    check(callRoute($kernel, 'POST', $url, $gps)->getStatusCode() === 401, 'GPS endpoint rejects requests without feed token');
    check(callRoute($kernel, 'POST', $url, array_replace($gps, ['latitude' => 91]), 'gps-fixture-token')->getStatusCode() === 422,
        'GPS rejects coordinates outside valid range');
    $response = callRoute($kernel, 'POST', $url, ['events' => [
        $gps, $gps,
        array_replace($gps, ['event_id' => 'ping-2', 'event_type' => 'harsh_braking']),
        array_replace($gps, ['vehicle_id' => $secondId, 'event_id' => 'unassigned']),
    ]], 'gps-fixture-token');
    check($response->getStatusCode() === 200 && json_decode($response->getContent(), true) === ['accepted' => 3, 'duplicates' => 1],
        'GPS batch stores valid distinct events and drops duplicates');
    $response = callRoute($kernel, 'POST', $url, $gps, 'gps-fixture-token');
    check(json_decode($response->getContent(), true) === ['accepted' => 0, 'duplicates' => 1] && TelematicsEvent::count() === 3, 'GPS retries are idempotent');
    check(TelematicsEvent::where('trip_id', $tripId)->where('event_type', 'harsh_braking')->where('driver_id', $driverId)->exists(),
        'harsh braking links to the active trip and driver');
    check(TelematicsEvent::where('vehicle_id', $secondId)->whereNull('trip_id')->exists(), 'GPS for an idle vehicle remains unassigned');
    $response = callRoute($kernel, 'GET', "/api/telematics/{$vehicleId}/track", token: 'gps-fixture-token');
    check(count(json_decode($response->getContent(), true)['waypoints']) === 2, 'vehicle track returns stored GPS data');
    check(callRoute($kernel, 'GET', "/trips/{$tripId}/telematics")->getStatusCode() === 200, 'manager can read the trip GPS panel API');
    $details = callRoute($kernel, 'GET', "/trips/{$tripId}", json: false);
    check($details->getStatusCode() === 200 && str_contains($details->getContent(), 'GPS telemetry'), 'trip details render the live telemetry panel');
    check(str_contains($details->getContent(), 'data-gps-toggle class=')
        && str_contains($details->getContent(), 'Vehicle location')
        && str_contains($details->getContent(), 'Safety events')
        && ! str_contains($details->getContent(), 'Simulate harsh braking'),
        'active trip shows location and safety panels without a manual braking control');

    Http::preventStrayRequests();
    Http::fake([
        'gps-test.example.test/*' => function (OutboundRequest $request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            return Http::response(['features' => ($query['q'] ?? '') === 'Gulshan' ? [[
                'properties' => ['name' => 'Gulshan', 'city' => 'Dhaka'],
                'geometry' => ['type' => 'Point', 'coordinates' => [90.4078228, 23.8007776]],
            ]] : []]);
        },
    ]);
    config(['fleetcare.telematics_token' => null]);
    Auth::guard('web')->setUser($driverUser);
    check(callRoute($kernel, 'POST', $simulatePath, $demoSample)->getStatusCode() === 403, 'drivers cannot inject demo readings');
    Auth::guard('web')->setUser($manager);

    Carbon::setTestNow(now()->addSecond());
    $first = json_decode(callRoute($kernel, 'POST', $simulatePath, ['step' => 0])->getContent(), true);
    check($first['latest']['latitude'] === 23.8007776 && $first['latest']['longitude'] === 90.4078228
        && $first['demo_origin']['label'] === 'Gulshan, Dhaka', 'simulation starts at the dispatch origin from the address lookup');

    Carbon::setTestNow(now()->addSecond());
    $second = json_decode(callRoute($kernel, 'POST', $simulatePath, ['step' => 1, 'braking' => true])->getContent(), true);
    $movedMeters = ($second['latest']['latitude'] - $first['latest']['latitude']) * 111320 / 0.866;
    check($second['latest']['event_type'] === 'position' && abs($movedMeters - 23.61) < 0.1,
        'the marker moves about 24 metres per reading at 34 km/h and browser cannot trigger braking');

    Carbon::setTestNow(now()->addSecond());
    $simulated = callRoute($kernel, 'POST', $simulatePath, $demoSample);
    $sample = json_decode($simulated->getContent(), true)['latest'] ?? [];
    check($simulated->getStatusCode() === 200 && $sample['source'] === 'browser_demo'
        && $sample['event_type'] === 'harsh_braking' && $sample['trip_id'] === $tripId
        && $sample['speed_kmh'] == 12 && is_numeric($sample['latitude']) && is_numeric($sample['longitude']),
        'simulator records automatic braking, speed and coordinates without a device token');
    foreach ([7 => 12, 8 => 24, 10 => 31, 12 => 40, 14 => 41] as $step => $speed) {
        Carbon::setTestNow(now()->addSeconds(3));
        $data = json_decode(callRoute($kernel, 'POST', $simulatePath, ['step' => $step])->getContent(), true);
        check($data['latest']['speed_kmh'] == $speed && $data['latest']['event_type'] === 'position',
            'normal readings resume after braking at step '.$step);
    }
    Http::assertSentCount(1);
    Http::assertSent(fn (OutboundRequest $request) => str_contains($request->url(), 'q=Gulshan'));
    check(true, 'only the saved dispatch address is looked up once across the GPS readings');

    $trip->update(['route_details' => ['origin' => 'Unknown test address', 'destination' => 'Client']]);
    $eventCount = TelematicsEvent::count();
    check(callRoute($kernel, 'POST', $simulatePath, ['step' => 0])->getStatusCode() === 422
        && TelematicsEvent::count() === $eventCount, 'an unrecognized origin does not create a reading at a fallback location');

    $persistedFeed = json_decode(callRoute($kernel, 'GET', "/trips/{$tripId}/telematics")->getContent(), true);
    check(! in_array('harsh_braking', array_column($persistedFeed['recent'], 'event_type'), true)
        && $persistedFeed['safety']['total'] === 2
        && $persistedFeed['safety']['recent'][0]['source'] === 'browser_demo'
        && $persistedFeed['safety']['recent'][0]['event_type'] === 'harsh_braking',
        'trip safety history retains simulated and device events after the live feed rolls forward');
    config(['fleetcare.telematics_simulator' => false]);
    check(callRoute($kernel, 'POST', $simulatePath, $demoSample)->getStatusCode() === 403, 'demo endpoint respects the simulator setting');
    config(['fleetcare.telematics_simulator' => true]);

    Carbon::setTestNow($trip->scheduled_end_time);
    callRoute($kernel, 'PATCH', "/trips/{$tripId}/status", ['status' => Trip::STATUS_COMPLETED], json: false);
    check($trip->fresh()->actual_end_time !== null && $trip->fresh()->status === Trip::STATUS_COMPLETED, 'completing trip records actual arrival');
    check(callRoute($kernel, 'POST', $simulatePath, $demoSample)->getStatusCode() === 409, 'completed trips reject further demo readings');

    Carbon::setTestNow($shift->starts_at);
    Auth::guard('web')->setUser($otherUser);
    check(callRoute($kernel, 'GET', "/trips/{$tripId}/telematics")->getStatusCode() === 403, 'a different driver cannot read private trip telemetry');
    $attendancePath = '/driver-shifts/'.$shift->getKey().'/attendance';
    check(callRoute($kernel, 'PATCH', $attendancePath, ['action' => 'check_in'])->getStatusCode() === 403, 'a different driver cannot change attendance');

    Auth::guard('web')->setUser($driverUser);
    $duePage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check($duePage->getStatusCode() === 200 && str_contains($duePage->getContent(), 'value="check_in"'),
        'assigned driver sees an enabled check-in button at duty start');
    callRoute($kernel, 'PATCH', $attendancePath, ['action' => 'check_in'], json: false);
    check($shift->fresh()->checked_in_at !== null, 'assigned driver can check in');
    $earlyCheckout = callRoute($kernel, 'PATCH', $attendancePath, ['action' => 'check_out'], json: false);
    $warning = 'You cannot check out before your duty ends at '.$shift->ends_at->format('g:i A').'.';
    check($earlyCheckout->getStatusCode() === 302 && session('error') === $warning
        && $shift->fresh()->checked_out_at === null, 'early checkout redirects with the duty end time and preserves check-in');
    $warningPage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check(str_contains($warningPage->getContent(), $warning) && str_contains($warningPage->getContent(), 'bg-red-50'),
        'early checkout warning renders in the red notification banner');

    Carbon::setTestNow($shift->ends_at);
    $atEndPage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check($shift->fresh()->attendance_status === 'Checked in'
        && str_contains($atEndPage->getContent(), 'value="check_out"')
        && str_contains($atEndPage->getContent(), '0 min so far'),
        'at duty end a checked-in driver retains checkout with zero overtime');
    Carbon::setTestNow($shift->ends_at->copy()->addMinutes(35));
    $latePage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check($shift->fresh()->attendance_status === 'Checked in' && $shift->fresh()->checked_out_at === null
        && str_contains($latePage->getContent(), 'value="check_out"')
        && str_contains($latePage->getContent(), '35 min so far'),
        'late duty stays checked in and shows checkout and live overtime');
    callRoute($kernel, 'PATCH', $attendancePath, ['action' => 'check_out'], json: false);
    check($shift->fresh()->overtime_minutes === 35, 'checkout records actual overtime minutes');
    check($shift->fresh()->attendance_status === 'Completed', 'manual checkout completes the duty');
    $completedPage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check(! str_contains($completedPage->getContent(), 'name="action"')
        && str_contains($completedPage->getContent(), '35 min'), 'completed duty shows saved overtime and no attendance button');

    $missed = DriverShift::create([
        'driver_id' => $driverId, 'type' => DriverShift::DUTY,
        'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2),
    ]);
    Carbon::setTestNow($missed->ends_at);
    $missedPage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check($missed->fresh()->attendance_status === 'Missed' && $missed->fresh()->overtime_minutes === null
        && str_contains($missedPage->getContent(), 'Check-in window ended'),
        'a duty without check-in becomes missed at its end and earns no overtime');
    Auth::guard('web')->setUser($otherUser);
    $otherPage = callRoute($kernel, 'GET', '/driver-shifts', json: false);
    check(str_contains($otherPage->getContent(), 'No shifts found.'), 'a driver only sees shifts assigned to their profile');

    echo "Dispatch, GPS and driver schedule verification passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    $failed = true;
} finally {
    Carbon::setTestNow();
    $db->drop();
}

exit($failed ? 1 : 0);
