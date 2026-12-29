<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\ClientBooking;
use App\Models\Driver;
use App\Models\DriverDocument;
use App\Models\DriverShift;
use App\Models\Incident;
use App\Models\InsurancePolicy;
use App\Models\SignupRequest;
use App\Models\SparePart;
use App\Models\TelematicsEvent;
use App\Models\Tire;
use App\Models\TollExpense;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\ClientBookingService;
use App\Services\DriverScoreService;
use App\Services\FleetAlertService;
use App\Services\FuelEfficiencyService;
use App\Services\InventoryService;
use App\Services\TireService;
use App\Services\TripCostService;
use App\Services\WaybillService;
use App\Services\WorkOrderClosureService;
use App\Services\WorkOrderInventoryService;
use Dompdf\Dompdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Connected demo data: every driver has a login and a vehicle they drive, every
 * trip comes from a client's booking, and fuel, tolls, repairs, parts, tires and
 * documents all hang off those same records.
 *
 * Runs on an EMPTY database only, and deletes nothing:
 *   php artisan migrate
 *   php artisan db:seed --class=DemoStorySeeder
 */
class DemoStorySeeder extends Seeder
{
    /** Shared password of every demo account. Local demonstration only. */
    private const PASSWORD = 'password';

    private User $manager;

    private User $mechanic;

    /** @var array<string, User> */
    private array $clients = [];

    /** @var array<string, Driver> */
    private array $drivers = [];

    /** @var array<string, Vehicle> */
    private array $vehicles = [];

    /** @var array<string, float> */
    private array $odometer = [];

    public function run(): void
    {
        if (User::count() || Vehicle::count() || Trip::count()) {
            throw new RuntimeException('DemoStorySeeder needs an empty database. Point DB_DATABASE at a new name first.');
        }

        $this->accounts();
        $this->vehiclesAndDrivers();
        Auth::setUser($this->manager);

        $this->completedTrips();
        $this->currentAndUpcomingBookings();
        $this->incidentsAndShifts();
        $this->maintenance();
        $this->documentsAndPolicies();
        $this->historyAndRequests();

        $scores = app(DriverScoreService::class);
        foreach ([2, 1, 0] as $monthsAgo) {
            $scores->recalculateAll(now()->startOfMonth()->subMonths($monthsAgo)->format('Y-m'));
        }

        app(FleetAlertService::class)->refresh();

        $this->command?->info('Demo story ready. Every account signs in with the password in this file.');
    }

    private function user(string $email, string $name, string $role, string $department): User
    {
        return User::create([
            'name' => $name, 'email' => $email, 'password' => self::PASSWORD,
            'role' => $role, 'department' => $department, 'is_active' => true,
        ]);
    }

    private function accounts(): void
    {
        $this->user('admin@fleetcare.app', 'System Administrator', User::ROLE_SUPER_ADMIN, 'Executive Management');
        $this->manager = $this->user('fleet.manager@fleetcare.app', 'Rafiq Hossain', User::ROLE_FLEET_MANAGER, 'Logistics & Transport');
        $this->mechanic = $this->user('maintenance@fleetcare.app', 'Kamal Uddin', User::ROLE_MAINTENANCE_STAFF, 'Engineering & Maintenance');
        $this->user('finance@fleetcare.app', 'Nadia Karim', User::ROLE_FINANCE, 'Operations');

        foreach ([
            'operations' => ['client@fleetcare.app', 'Farhana Akter', 'Operations'],
            'sales'      => ['sales.client@fleetcare.app', 'Imran Chowdhury', 'Sales & Marketing'],
            'field'      => ['field.client@fleetcare.app', 'Tania Sultana', 'Field Support'],
            'executive'  => ['exec.client@fleetcare.app', 'Arif Mahmud', 'Executive Management'],
        ] as $key => [$email, $name, $department]) {
            // client@ keeps the role it has in DatabaseSeeder, which the assistant check expects.
            $this->clients[$key] = $this->user($email, $name, $key === 'operations' ? User::ROLE_CLIENT : User::ROLE_INTERNAL_CLIENT, $department);
        }
    }

    private function vehiclesAndDrivers(): void
    {
        // plate, make, model, year, type, department, state, fuel, odometer now at the first trip, service due after
        foreach ([
            'van'    => ['DHA-GA-11-1234', 'Toyota', 'HiAce Super GL', 2022, 'Van', 'Logistics & Transport', Vehicle::LIFECYCLE_ACTIVE, 'CNG', 46000, 6000],
            'suv'    => ['DHA-GHA-11-5678', 'Mitsubishi', 'Pajero Sport', 2021, 'SUV', 'Executive Management', Vehicle::LIFECYCLE_ACTIVE, 'Octane', 30500, 6000],
            'pickup' => ['DHA-THA-12-2468', 'Toyota', 'Hilux', 2023, 'Pickup', 'Field Support', Vehicle::LIFECYCLE_ACTIVE, 'Diesel', 18200, 300],
            'car'    => ['DHA-KA-31-7755', 'Toyota', 'Axio', 2020, 'Sedan', 'Sales & Marketing', Vehicle::LIFECYCLE_ACTIVE, 'Octane', 52400, 6000],
            'truck'  => ['DHA-TA-14-9988', 'Tata', 'Ultra Cargo Truck', 2020, 'Truck', 'Logistics & Transport', Vehicle::LIFECYCLE_IN_MAINTENANCE, 'Diesel', 91200, 4000],
            'old'    => ['DHA-CHA-09-4321', 'Nissan', 'Caravan', 2014, 'Van', 'Operations', Vehicle::LIFECYCLE_RETIRED, 'Diesel', 285400, 4000],
        ] as $key => [$plate, $make, $model, $year, $type, $department, $state, $fuel, $km]) {
            $retired = $state === Vehicle::LIFECYCLE_RETIRED;
            $this->vehicles[$key] = Vehicle::create([
                'plate_number' => $plate, 'make' => $make, 'model' => $model, 'year' => $year,
                'vehicle_type' => $type, 'department' => $department, 'lifecycle_state' => $state,
                'engine_number' => "ENG-{$year}-{$plate}", 'chassis_number' => "CHS-{$year}-{$plate}",
                'fuel_type' => $fuel, 'fuel_capacity_l' => 70, 'odometer_km' => (float) $km,
                'insurance_expiry' => $retired ? now()->subMonth() : ($key === 'pickup' ? now()->addDays(20) : now()->addDays(240)),
                'registration_expiry' => $retired ? now()->subMonths(2) : now()->addMonths(14),
                'acquisition_date' => now()->subYears(2),
                'status_notes' => $retired ? 'Decommissioned from service' : null,
            ]);
            $this->odometer[$key] = (float) $km;
        }

        // key, name, email, NID, licence, class, licence days left, medical days left
        foreach ([
            'alam'   => ['Mohammad', 'Alam', 'driver1@fleetcare.app', '19902692518000123', 'LIC-DHA-2021-99823', 'Heavy', 540, 270],
            'sumon'  => ['Sumon', 'Chandra', 'driver2@fleetcare.app', '19942692518000456', 'LIC-DHA-2019-11029', 'Medium', 15, 120],
            'rahim'  => ['Rahim', 'Sheikh', 'driver3@fleetcare.app', '19882692518000321', 'LIC-DHA-2022-30417', 'Medium', 700, 300],
            'jashim' => ['Jashim', 'Ahmed', 'driver4@fleetcare.app', '19962692518000654', 'LIC-DHA-2023-50982', 'Light', 900, 200],
            'kamal'  => ['Kamal', 'Hasan', 'driver5@fleetcare.app', '19872692518000789', 'LIC-CTG-2018-44912', 'Light', -10, -2],
        ] as $key => [$first, $last, $email, $nid, $licence, $class, $licenceDays, $medicalDays]) {
            $login = $this->user($email, "{$first} {$last}", User::ROLE_DRIVER, 'Logistics & Transport');
            $this->drivers[$key] = Driver::create([
                'user_id' => (string) $login->getKey(),
                'employee_id' => 'EMP-DRV-00'.(count($this->drivers) + 1),
                'first_name' => $first, 'last_name' => $last, 'email' => $email, 'NID' => $nid,
                'contact_phone' => '+88017000000'.(10 + count($this->drivers)),
                'blood_group' => 'O+', 'license_number' => $licence, 'license_class' => $class,
                'license_expiry' => now()->addDays($licenceDays),
                'medical_clearance_expiry' => now()->addDays($medicalDays),
                'status' => Driver::STATUS_ACTIVE,
            ]);
        }
    }

    private function booking(string $client, array $route, Carbon $start, Carbon $end, string $status, array $extra = []): ClientBooking
    {
        $user = $this->clients[$client];
        // Bookings for coming days were still asked for and approved in the past.
        $requestedAt = $start->copy()->subDays(3)->min(now()->subDays(2));
        $approvedAt = $start->copy()->subDays(2)->min(now()->subDay());
        $events = [['event' => 'Requested', 'detail' => 'Transport requested', 'at' => $requestedAt->toIso8601String(), 'actor_id' => (string) $user->getKey()]];

        if (in_array($status, [ClientBooking::STATUS_APPROVED, ClientBooking::STATUS_ASSIGNED], true)) {
            $events[] = ['event' => 'Approved', 'detail' => null, 'at' => $approvedAt->toIso8601String(), 'actor_id' => (string) $this->manager->getKey()];
            $extra += ['reviewed_by' => (string) $this->manager->getKey(), 'reviewed_at' => $approvedAt];
        }

        $booking = ClientBooking::create($extra + [
            'client_id' => (string) $user->getKey(), 'department' => $user->department,
            'pickup_location' => $route[0], 'dropoff_location' => $route[1], 'purpose' => $route[3],
            'load_size' => $route[4], 'passenger_count' => 2, 'contact_phone' => '+8801800000000',
            'requested_start' => $start, 'requested_end' => $end,
            'status' => $status, 'status_history' => $events,
        ]);
        $booking->forceFill(['created_at' => $requestedAt])->save();

        return $booking;
    }

    /** Same waybill the Dispatch page issues, including the downloadable PDF. */
    private function waybill(Trip $trip): void
    {
        $waybills = app(WaybillService::class);
        $trip->forceFill(['waybill' => $waybills->snapshot($trip)])->save();
        $waybills->generate($trip);
    }

    /** A clearly marked placeholder file, so the document vault has something to download. */
    private function sampleFile(Driver $driver, string $type, string $number): array
    {
        $pdf = new Dompdf();
        $pdf->loadHtml('<h1>SAMPLE - demonstration only</h1><p>'.e($type).'<br>'.e($driver->full_name).'<br>'.e($number).'</p>');
        $pdf->render();
        $content = $pdf->output();
        $name = 'sample-'.Str::slug($type).'.pdf';
        $path = 'driver_vault/'.$driver->getKey().'/'.$name;
        Storage::disk('local')->put($path, $content);

        return ['file_path' => $path, 'file_name' => $name, 'file_size' => strlen($content), 'mime_type' => 'application/pdf'];
    }

    private function fill(string $vehicle, string $driver, float $litres, Carbon $at, ?string $tripId = null): void
    {
        app(FuelEfficiencyService::class)->recordFuelLog([
            'vehicle_id' => (string) $this->vehicles[$vehicle]->getKey(),
            'driver_id' => (string) $this->drivers[$driver]->getKey(),
            'trip_id' => $tripId,
            'liters' => round($litres, 2), 'cost' => round($litres * 118, 2),
            'odometer' => $this->odometer[$vehicle], 'logged_at' => $at,
            'recorded_by' => (string) $this->manager->getKey(),
            'fuel_station' => 'Meghna Petroleum, Tejgaon', 'payment_method' => 'Fleet Card',
        ]);
    }

    private function toll(Trip $trip, string $type, float $amount, string $place): void
    {
        TollExpense::create([
            'trip_id' => (string) $trip->getKey(), 'vehicle_id' => $trip->vehicle_id, 'driver_id' => $trip->driver_id,
            'type' => $type, 'location_name' => $place, 'amount' => $amount,
            'logged_by' => (string) $this->manager->getKey(), 'logged_at' => $trip->actual_end_time,
            'receipt_path' => $this->sampleReceipt($place, $amount),
        ]);
    }

    private function sampleReceipt(string $place, float $amount): string
    {
        $pdf = new Dompdf();
        $pdf->loadHtml('<h1>SAMPLE - demonstration only</h1><p>'.e($place).'<br>BDT '.number_format($amount, 2).'</p>');
        $pdf->render();
        $path = TollExpense::RECEIPT_DIR.'/sample-'.Str::uuid().'.pdf';
        Storage::disk(TollExpense::RECEIPT_DISK)->put($path, $pdf->output());

        return $path;
    }

    /** A drawn placeholder picture with the word SAMPLE, for incident photos. */
    private function samplePhoto(string $code): array
    {
        $font = [
            'S' => ['01111', '10000', '01110', '00001', '11110'], 'A' => ['01110', '10001', '11111', '10001', '10001'],
            'M' => ['10001', '11011', '10101', '10001', '10001'], 'P' => ['11110', '10001', '11110', '10000', '10000'],
            'L' => ['10000', '10000', '10000', '10000', '11111'], 'E' => ['11111', '10000', '11110', '10000', '11111'],
        ];
        $rows = '';
        for ($y = 0; $y < 300; $y++) {
            $row = "\0";
            for ($x = 0; $x < 480; $x++) {
                $col = intdiv($x - 60, 10);
                $line = intdiv($y - 125, 10);
                $letter = $col >= 0 && $col < 36 ? intdiv($col, 6) : -1;
                $ink = $letter >= 0 && $y >= 125 && $line < 5 && $col % 6 < 5
                    && $font['SAMPLE'[$letter]][$line][$col % 6] === '1';
                $row .= $ink ? "\x33\x41\x55" : "\xe2\xe8\xf0";
            }
            $rows .= $row;
        }
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 480, 300, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($rows)).$chunk('IEND', '');
        $path = Incident::photoDirectory($code).'/sample.png';
        Storage::disk(Incident::PHOTO_DISK)->put($path, $png);

        return ['path' => $path, 'original_name' => 'sample.png', 'uploaded_at' => now()->toIso8601String()];
    }

    /** Six months of delivered trips, each one requested by a client. */
    private function completedTrips(): void
    {
        $routes = [
            ['Dhaka Head Office', 'Chattogram Warehouse', 262, 'Inventory delivery', '10 boxes / 300 kg'],
            ['Banani Office', 'Gazipur Factory', 48, 'Factory inspection visit', '4 passengers'],
            ['Uttara Branch', 'Narayanganj Depot', 56, 'Spare material transfer', '6 cartons'],
            ['Motijheel Office', 'Hazrat Shahjalal Airport', 24, 'Airport pickup', '2 passengers'],
            ['Tejgaon Hub', 'Cumilla Site Office', 97, 'Field equipment delivery', '2 generators'],
            ['Dhaka Head Office', 'Sylhet Regional Office', 240, 'Quarterly review visit', '3 passengers'],
        ];
        // Days ago of each vehicle's trips; each vehicle has its own usual driver and client.
        $plan = [
            'van'    => ['alam', 'operations', [150, 118, 86, 57, 33, 12]],
            'suv'    => ['sumon', 'executive', [144, 111, 80, 50, 27, 8]],
            'pickup' => ['rahim', 'field', [138, 104, 73, 44, 20, 5]],
            'car'    => ['jashim', 'sales', [132, 98, 66, 38, 16, 3]],
            'truck'  => ['kamal', 'operations', [140, 95, 60, 30, 14]],
        ];
        $costs = app(TripCostService::class);
        $n = 0;

        foreach ($plan as $vehicle => [$driver, $client, $days]) {
            $this->fill($vehicle, $driver, 40, now()->subDays($days[0] + 2)->setTime(7, 0));

            foreach ($days as $i => $daysAgo) {
                $route = $routes[$n++ % count($routes)];
                $km = $route[2];
                $start = now()->subDays($daysAgo)->setTime(8, 0)->startOfMinute();
                $end = $start->copy()->addHours((int) ceil($km / 35) + 1);
                $late = ($driver === 'rahim' && $i % 3 === 2) || ($driver === 'sumon' && $i === 3);
                $booking = $this->booking($client, $route, $start, $end->copy()->addHours(2), ClientBooking::STATUS_ASSIGNED);

                $trip = Trip::create([
                    'vehicle_id' => (string) $this->vehicles[$vehicle]->getKey(),
                    'driver_id' => (string) $this->drivers[$driver]->getKey(),
                    'client_booking_id' => (string) $booking->getKey(),
                    'status' => Trip::STATUS_COMPLETED,
                    'route_details' => ['origin' => $route[0], 'destination' => $route[1], 'distance_km' => $km],
                    'purpose' => $route[3], 'authorized_by' => (string) $this->manager->getKey(),
                    'scheduled_time' => $start, 'scheduled_end_time' => $end,
                    'actual_start_time' => $start, 'actual_end_time' => $late ? $end->copy()->addHours(2) : $end,
                    'start_odometer_km' => $this->odometer[$vehicle],
                    'end_odometer_km' => $this->odometer[$vehicle] += $km,
                ]);
                $this->waybill($trip);

                $history = $booking->status_history;
                $history[] = ['event' => 'Scheduled', 'detail' => 'Vehicle and driver assigned', 'at' => $start->copy()->subDay()->toIso8601String(), 'actor_id' => (string) $this->manager->getKey()];
                $history[] = ['event' => 'Completed', 'detail' => null, 'at' => $end->toIso8601String(), 'actor_id' => (string) $this->manager->getKey()];
                $booking->forceFill(['trip_id' => (string) $trip->getKey(), 'status_history' => $history])->save();

                // About 10 km per litre; one deliberately poor fill shows the fuel anomaly alert.
                $kmPerLitre = ($vehicle === 'pickup' && $i === 4) ? 6.0 : 10.0 + ($i % 3) * 0.3;
                $this->fill($vehicle, $driver, $km / $kmPerLitre, $trip->actual_end_time, (string) $trip->getKey());

                if ($km > 60) {
                    $this->toll($trip, TollExpense::TYPE_TOLL, 450, 'Meghna Bridge Toll Plaza');
                }
                if ($i % 2 === 0) {
                    $this->toll($trip, TollExpense::TYPE_PARKING, 150, $route[1]);
                }
                $costs->recalculateTripOperatingCost((string) $trip->getKey());

                if (($driver === 'sumon' || $driver === 'rahim') && $i >= 4) {
                    TelematicsEvent::query()->newModelInstance()->forceFill([
                        'trip_id' => (string) $trip->getKey(), 'vehicle_id' => $trip->vehicle_id, 'driver_id' => $trip->driver_id,
                        'event_type' => $driver === 'sumon' ? 'speeding' : 'harsh_braking', 'source' => 'device',
                        'recorded_at' => $start->copy()->addHour(), 'latitude' => 23.78, 'longitude' => 90.41, 'speed_kmh' => 92.0,
                    ])->save();
                }
            }
        }

        foreach ($this->vehicles as $key => $vehicle) {
            $next = ['van' => 6000, 'suv' => 6000, 'pickup' => 300, 'car' => 6000, 'truck' => 4000, 'old' => 4000][$key];
            $vehicle->forceFill([
                'odometer_km' => $this->odometer[$key],
                'last_service_km' => $this->odometer[$key] - 4000,
                'next_service_km' => $this->odometer[$key] + $next,
                'last_service_date' => now()->subMonths(3),
                'next_service_date' => now()->addMonths(3),
            ])->save();
        }
    }

    private function currentAndUpcomingBookings(): void
    {
        $bookings = app(ClientBookingService::class);

        // On the road right now.
        $route = ['Gulshan Office', 'Cox\'s Bazar Regional Office', 390, 'Sample delivery', '4 cartons'];
        $start = now()->subHour()->startOfMinute();
        $end = now()->addDay()->setTime(20, 0)->startOfMinute();
        $booking = $this->booking('sales', $route, $start, $end, ClientBooking::STATUS_ASSIGNED);
        $trip = Trip::create([
            'vehicle_id' => (string) $this->vehicles['car']->getKey(),
            'driver_id' => (string) $this->drivers['jashim']->getKey(),
            'client_booking_id' => (string) $booking->getKey(),
            'status' => Trip::STATUS_IN_PROGRESS,
            'route_details' => ['origin' => $route[0], 'destination' => $route[1], 'distance_km' => $route[2]],
            'purpose' => $route[3], 'authorized_by' => (string) $this->manager->getKey(),
            'scheduled_time' => $start, 'scheduled_end_time' => $end, 'actual_start_time' => $start,
            'start_odometer_km' => $this->odometer['car'],
        ]);
        $this->waybill($trip);
        $booking->forceFill(['trip_id' => (string) $trip->getKey()])->save();
        foreach ([[55, 23.7925, 90.4078, 24], [40, 23.7461, 90.4742, 41], [25, 23.6850, 90.5550, 52], [10, 23.6238, 90.6500, 47]] as [$ago, $lat, $lng, $speed]) {
            TelematicsEvent::query()->newModelInstance()->forceFill([
                'trip_id' => (string) $trip->getKey(), 'vehicle_id' => $trip->vehicle_id, 'driver_id' => $trip->driver_id,
                'event_type' => 'position', 'source' => 'device', 'recorded_at' => now()->subMinutes($ago),
                'latitude' => $lat, 'longitude' => $lng, 'speed_kmh' => (float) $speed, 'fuel_percentage' => 62.0 + $ago / 10,
            ])->save();
        }

        // Assigned for tomorrow, through the same rules the Dispatch page uses.
        $start = now()->addDay()->setTime(9, 0)->startOfMinute();
        $booking = $this->booking('executive', ['Dhaka Head Office', 'Hazrat Shahjalal Airport', 18, 'Guest airport pickup', '2 passengers'],
            $start, $start->copy()->addHours(4), ClientBooking::STATUS_APPROVED);
        $bookings->dispatchApprovedBooking($booking, [
            'vehicle_id' => (string) $this->vehicles['suv']->getKey(),
            'driver_id' => (string) $this->drivers['sumon']->getKey(),
            'scheduled_time' => $start, 'scheduled_end_time' => $start->copy()->addHours(3),
            'route_details' => ['distance_km' => 18],
        ]);
        app(WaybillService::class)->generate(Trip::where('client_booking_id', (string) $booking->getKey())->firstOrFail());

        // Approved and waiting: assign a vehicle and driver to this one during the demonstration.
        $start = now()->addDays(3)->setTime(9, 0)->startOfMinute();
        $this->booking('operations', ['Dhaka Head Office', 'Chattogram Warehouse', 262, 'Urgent stock delivery', '12 boxes / 350 kg'],
            $start, $start->copy()->addHours(10), ClientBooking::STATUS_APPROVED);

        // Waiting for the Fleet Manager.
        foreach ([['field', 4, ['Uttara Branch', 'Gazipur Factory', 30, 'Technician visit', '3 passengers']],
                  ['sales', 5, ['Banani Office', 'Narayanganj Depot', 28, 'Client presentation', '2 passengers']]] as [$client, $inDays, $route]) {
            $start = now()->addDays($inDays)->setTime(10, 0)->startOfMinute();
            $this->booking($client, $route, $start, $start->copy()->addHours(4), ClientBooking::STATUS_PENDING);
        }

        $start = now()->addDay()->setTime(6, 0)->startOfMinute();
        $this->booking('field', ['Tejgaon Hub', 'Cox\'s Bazar', 390, 'Weekend outing', '8 passengers'], $start, $start->copy()->addHours(12),
            ClientBooking::STATUS_REJECTED, ['rejection_reason' => 'Personal travel is not covered by the fleet policy.']);
    }

    private function incidentsAndShifts(): void
    {
        $history = fn (string $status, Carbon $at) => [['from' => null, 'to' => $status, 'by' => (string) $this->manager->getKey(), 'by_name' => $this->manager->name, 'note' => 'Incident logged.', 'at' => $at->toIso8601String()]];

        foreach ([
            ['INC-2026-0001', 'suv', 'sumon', 'near_miss', 'minor', Incident::STATUS_CLOSED, 50, 'Banani Flyover', 'A motorcycle cut in front; the driver braked in time.', ['driver_at_fault' => false, 'closure_note' => 'Dashcam shows the other rider at fault.']],
            ['INC-2026-0002', 'truck', 'alam', 'breakdown', 'moderate', Incident::STATUS_UNDER_INVESTIGATION, 9, 'Cumilla Highway', 'Engine overheated and the truck had to be towed.', null],
            ['INC-2026-0003', 'pickup', 'rahim', 'collision', 'minor', Incident::STATUS_OPEN, 5, 'Narayanganj Depot Gate', 'Rear bumper scraped while reversing.', null],
            ['INC-2026-0004', 'car', 'jashim', 'near_miss', 'minor', Incident::STATUS_CLOSED, 40, 'Airport Road', 'Sudden lane change by a bus; no contact.', ['driver_at_fault' => false, 'closure_note' => 'No damage. Recorded for awareness.']],
            ['INC-2026-0005', 'truck', 'kamal', 'breakdown', 'minor', Incident::STATUS_CLOSED, 62, 'Gazipur Chowrasta', 'Flat tyre changed on the roadside.', ['driver_at_fault' => false, 'closure_note' => 'Spare fitted and the trip completed.']],
        ] as [$code, $vehicle, $driver, $category, $severity, $status, $daysAgo, $place, $text, $investigation]) {
            $at = now()->subDays($daysAgo)->setTime(15, 0)->startOfMinute();
            Incident::create(array_filter([
                'reference_code' => $code,
                'vehicle_id' => (string) $this->vehicles[$vehicle]->getKey(),
                'driver_id' => (string) $this->drivers[$driver]->getKey(),
                'category' => $category, 'severity' => $severity, 'status' => $status,
                'occurred_at' => $at, 'location' => $place, 'description' => $text,
                'investigation' => $investigation, 'photos' => [$this->samplePhoto($code)],
                'reported_by' => (string) $this->manager->getKey(),
                'status_history' => $history($status, $at),
            ], fn ($value) => $value !== null));
        }

        // Past shifts are checked out; upcoming ones stay clear of the bookings above.
        foreach ([
            ['alam', DriverShift::DUTY, -12, true], ['sumon', DriverShift::DUTY, -8, true], ['rahim', DriverShift::DUTY, -5, true],
            ['alam', DriverShift::DUTY, 6, false], ['sumon', DriverShift::REST, 5, false], ['rahim', DriverShift::DUTY, 7, false],
            ['jashim', DriverShift::DUTY, -20, true], ['jashim', DriverShift::DUTY, 6, false], ['kamal', DriverShift::DUTY, -45, true],
        ] as [$driver, $type, $offset, $done]) {
            $start = now()->addDays($offset)->setTime(8, 0)->startOfMinute();
            DriverShift::create([
                'driver_id' => (string) $this->drivers[$driver]->getKey(),
                'type' => $type, 'starts_at' => $start, 'ends_at' => $start->copy()->addHours(8),
                'scheduled_by' => (string) $this->manager->getKey(),
                'checked_in_at' => $done ? $start : null,
                'checked_out_at' => $done ? $start->copy()->addHours(9) : null,
                'overtime_minutes' => $done ? 60 : 0,
            ]);
        }

        // Alam is on duty now (check out after it ends); Rahim can check in during tomorrow's duty.
        foreach ([
            ['alam', now()->subHours(3)->startOfHour(), now()->addDay()->setTime(8, 0), true],
            ['rahim', now()->addDay()->setTime(7, 0), now()->addDay()->setTime(22, 0), false],
        ] as [$driver, $start, $end, $checkedIn]) {
            DriverShift::create([
                'driver_id' => (string) $this->drivers[$driver]->getKey(),
                'type' => DriverShift::DUTY, 'starts_at' => $start, 'ends_at' => $end,
                'scheduled_by' => (string) $this->manager->getKey(),
                'checked_in_at' => $checkedIn ? $start : null, 'checked_out_at' => null, 'overtime_minutes' => 0,
            ]);
        }
    }

    private function maintenance(): void
    {
        $vendors = [];
        foreach ([
            'workshop' => ['Dhaka Auto Repair Hub', 'repair_workshop', 'Workshop Desk', 'Tejgaon, Dhaka'],
            'spares'   => ['Metro Fleet Spares', 'spare_parts_supplier', 'Warehouse Desk', 'Motijheel, Dhaka'],
            'body'     => ['City Body Works', 'body_shop', 'Service Desk', 'Uttara, Dhaka'],
        ] as $key => [$name, $type, $contact, $address]) {
            $vendors[$key] = Vendor::create([
                'vendor_ref' => 'VEN-'.strtoupper($key), 'business_name' => $name, 'vendor_type' => $type,
                'contact_person' => $contact, 'phone' => '+8801700000001', 'address' => $address,
                'service_specialties' => [], 'is_active' => true,
            ]);
        }

        // Stock arrives through the inventory service, so the warehouse ledger matches the shelves.
        $inventory = app(InventoryService::class);
        $parts = [];
        foreach ([
            'oil'     => ['OIL-15W40-1L', 'Engine Oil 15W40', 'Lubricant', 'litre', 450, 8, 40],
            'filter'  => ['FILTER-OIL', 'Oil Filter', 'Filter', 'piece', 650, 6, 15],
            'gasket'  => ['GASKET-SET', 'Engine Gasket Set', 'Engine', 'set', 2500, 3, 2],
            'battery' => ['BATTERY-12V', '12V Battery', 'Battery', 'piece', 7500, 2, 4],
        ] as $key => [$sku, $name, $category, $unit, $cost, $reorder, $received]) {
            $parts[$key] = SparePart::create([
                'sku' => $sku, 'name' => $name, 'category' => $category, 'unit' => $unit,
                'unit_cost' => $cost, 'reorder_level' => $reorder, 'quantity_in_stock' => 0,
                'location' => 'Main Warehouse', 'is_active' => true,
            ]);
            $inventory->receive($parts[$key], [
                'request_id' => (string) Str::uuid(), 'quantity' => $received, 'unit_cost' => $cost, 'reference' => "GRN-{$sku}",
            ], $this->manager);
        }

        $order = fn (string $vehicle, string $scope, string $status, string $text, float $estimate, array $extra = []) => tap(new WorkOrder, fn (WorkOrder $o) => $o->forceFill($extra + [
            'vehicle_id' => (string) $this->vehicles[$vehicle]->getKey(),
            'scope' => $scope, 'status' => $status, 'description' => $text, 'estimated_cost' => $estimate,
            'labor_cost' => 0.0, 'cost' => 0.0, 'parts_consumed' => [],
            'requested_by' => (string) $this->mechanic->getKey(),
        ])->save());
        $approved = ['approved_by' => (string) $this->manager->getKey()];

        $order('car', WorkOrder::SCOPE_PREVENTIVE, WorkOrder::STATUS_PENDING_APPROVAL, '55,000 km service: oil, filter and brake check.', 6500);
        $order('pickup', WorkOrder::SCOPE_CORRECTIVE, WorkOrder::STATUS_APPROVED, 'Repair the scraped rear bumper.', 4000, $approved);

        $truck = $order('truck', WorkOrder::SCOPE_EMERGENCY, WorkOrder::STATUS_IN_PROGRESS, 'Engine overheating: replace gasket set and oil.', 18000, $approved + [
            'vendor_id' => (string) $vendors['workshop']->getKey(), 'labor_cost' => 3500.0, 'cost' => 3500.0, 'started_at' => now()->subDays(6),
        ]);
        $issue = app(WorkOrderInventoryService::class);
        foreach (['gasket' => 1, 'oil' => 8] as $part => $quantity) {
            $issue->issue($truck->fresh(), [
                'request_id' => (string) Str::uuid(), 'spare_part_id' => (string) $parts[$part]->getKey(), 'quantity' => $quantity,
            ], $this->mechanic);
        }

        $done = $order('van', WorkOrder::SCOPE_PREVENTIVE, WorkOrder::STATUS_COMPLETED, 'Scheduled oil and filter service.', 5000, $approved + [
            'vendor_id' => (string) $vendors['workshop']->getKey(), 'labor_cost' => 1500.0, 'cost' => 1500.0,
            'started_at' => now()->subDays(2), 'completed_date' => now()->startOfDay(), 'parts_reviewed_at' => now(),
            'odometer_at_service' => $this->odometer['van'], 'completed_by' => (string) $this->mechanic->getKey(),
        ]);
        app(WorkOrderClosureService::class)->close($done->fresh(), [
            'closure_confirmed' => '1', 'service_interval_days' => 180, 'service_interval_km' => 5000,
        ], $this->mechanic);

        foreach ([
            ['van', 'body', 'Repaint the sliding door after a scratch.', 6500, 6800, 70, 0],
            ['suv', 'body', 'Replace a cracked side mirror.', 3200, 3200, 46, 1],
            ['car', 'spares', 'Supply and fit a new 12V battery.', 8200, 7900, 55, 0],
            ['pickup', 'spares', 'Replace brake pads.', 4200, 4400, 34, 0],
        ] as [$vehicle, $vendor, $text, $estimate, $actual, $ago, $lateDays]) {
            $order($vehicle, WorkOrder::SCOPE_CORRECTIVE, WorkOrder::STATUS_CLOSED, $text, $estimate, $approved + [
                'vendor_id' => (string) $vendors[$vendor]->getKey(), 'labor_cost' => (float) $actual, 'cost' => (float) $actual,
                'scheduled_date' => now()->subDays($ago + $lateDays)->startOfDay(), 'completed_date' => now()->subDays($ago)->startOfDay(),
                'completed_by' => (string) $this->mechanic->getKey(), 'closed_at' => now()->subDays($ago),
            ]);
        }
        $done->fresh()->forceFill(['scheduled_date' => now()->startOfDay()])->save();

        $tires = app(TireService::class);
        $serial = 1000;
        foreach (['van', 'suv', 'pickup', 'car'] as $vehicle) {
            foreach (['Front Left', 'Front Right', 'Rear Left', 'Rear Right', 'Spare'] as $position) {
                $spare = $position === 'Spare';
                $tread = $spare ? 2.8 : 7.5;
                $tire = Tire::create([
                    'serial' => 'TIRE-'.++$serial, 'brand' => 'Apollo', 'size' => '205/75R16', 'purchase_cost' => 9200,
                    'status' => Tire::STATUS_IN_STOCK, 'current_tread_mm' => $tread, 'tread_mm' => $tread, 'minimum_tread_mm' => 3,
                    'replacement_required' => $spare, 'rotation_history' => [], 'tread_history' => [],
                ]);
                if (! $spare) {
                    $tires->change($tire, [
                        'request_id' => (string) Str::uuid(), 'action' => 'install',
                        'vehicle_id' => (string) $this->vehicles[$vehicle]->getKey(), 'position' => $position,
                        'odometer_km' => $this->odometer[$vehicle], 'tread_mm' => $tread, 'service_cost' => 300,
                    ], $this->manager);
                }
            }
        }
    }

    /** Lifecycle history, one truck due for service, audit entries and requests for the Super Admin. */
    private function historyAndRequests(): void
    {
        $change = fn (string $from, string $to, string $reason, Carbon $at) => [
            'from_state' => $from, 'to_state' => $to, 'reason' => $reason, 'changed_by_id' => (string) $this->manager->getKey(),
            'changed_by_name' => $this->manager->name, 'timestamp' => $at->toIso8601String(),
        ];
        foreach ($this->vehicles as $key => $vehicle) {
            $history = [$change('Unregistered', Vehicle::LIFECYCLE_ACTIVE, 'Registered into the fleet', now()->subYears(2))];
            if ($vehicle->lifecycle_state !== Vehicle::LIFECYCLE_ACTIVE) {
                $history[] = $change(Vehicle::LIFECYCLE_ACTIVE, $vehicle->lifecycle_state,
                    $key === 'truck' ? 'Engine overheating: sent to the workshop' : 'Decommissioned from service',
                    now()->subDays($key === 'truck' ? 6 : 60));
            }
            $vehicle->forceFill(['lifecycle_history' => $history])->save();
            AuditLog::record('vehicle.lifecycle_changed', 'Vehicle', (string) $vehicle->getKey(), null,
                ['plate_number' => $vehicle->plate_number, 'lifecycle_state' => $vehicle->lifecycle_state]);
        }
        $this->vehicles['truck']->forceFill(['next_service_km' => $this->odometer['truck'] - 200])->save();

        foreach ($this->drivers as $driver) {
            AuditLog::record('driver.documents_verified', 'Driver', (string) $driver->getKey(), null, ['name' => $driver->full_name]);
        }

        $admin = User::where('email', 'admin@fleetcare.app')->firstOrFail();
        SignupRequest::create([
            'name' => 'Nasir Uddin', 'email' => 'nasir.driver@example.com', 'password' => self::PASSWORD,
            'role' => User::ROLE_DRIVER, 'department' => 'Logistics & Transport', 'contact_phone' => '+8801711000001',
            'NID' => '19932692518000111', 'license_number' => 'LIC-DHA-2024-77001', 'license_class' => 'Light',
            'license_expiry' => now()->addYears(2), 'medical_clearance_expiry' => now()->addYear(),
            'status' => SignupRequest::STATUS_PENDING,
        ]);
        SignupRequest::create([
            'name' => 'Sharmin Nahar', 'email' => 'sharmin.client@example.com', 'password' => self::PASSWORD,
            'role' => User::ROLE_INTERNAL_CLIENT, 'department' => 'Operations', 'status' => SignupRequest::STATUS_PENDING,
        ]);
        SignupRequest::create([
            'name' => 'Unknown Applicant', 'email' => 'outside.person@example.com', 'password' => self::PASSWORD,
            'role' => User::ROLE_INTERNAL_CLIENT, 'department' => 'Operations', 'status' => SignupRequest::STATUS_REJECTED,
            'reviewed_by' => (string) $admin->getKey(), 'reviewed_at' => now()->subDays(4),
            'rejection_reason' => 'Not a member of the organisation.',
        ]);
    }

    private function documentsAndPolicies(): void
    {
        foreach ($this->drivers as $driver) {
            foreach ([
                [DriverDocument::TYPE_DRIVING_LICENSE, $driver->license_number, $driver->license_expiry],
                [DriverDocument::TYPE_MEDICAL_CLEARANCE, 'MED-'.$driver->employee_id, $driver->medical_clearance_expiry],
                [DriverDocument::TYPE_NID, $driver->NID, null],
            ] as [$type, $number, $expiry]) {
                DriverDocument::create([
                    'driver_id' => (string) $driver->getKey(), 'document_type' => $type, 'document_number' => $number,
                    'issue_date' => now()->subYears(2), 'expiry_date' => $expiry,
                    'status' => match (true) {
                        $expiry !== null && $expiry->isPast() => DriverDocument::STATUS_EXPIRED,
                        $expiry !== null && $expiry->lt(now()->addDays(30)) => DriverDocument::STATUS_EXPIRING_SOON,
                        default => DriverDocument::STATUS_VALID,
                    },
                    'verified_by' => $this->manager->name, 'verified_at' => now()->subMonth(),
                ] + $this->sampleFile($driver, $type, $number));
            }
        }

        $number = 0;
        foreach ($this->vehicles as $key => $vehicle) {
            if ($key === 'old') {
                continue;
            }
            foreach ([
                [InsurancePolicy::TYPE_INSURANCE, 'Green Delta Insurance', $key === 'pickup' ? 20 : 240, 1500000, 24500],
                [InsurancePolicy::TYPE_FITNESS, 'BRTA Dhaka Metro', $key === 'suv' ? 12 : 200, 0, 4800],
                [InsurancePolicy::TYPE_TAX_TOKEN, 'BRTA Revenue', $key === 'van' ? 26 : 300, 0, 7500],
            ] as [$type, $provider, $daysLeft, $cover, $premium]) {
                InsurancePolicy::create([
                    'vehicle_id' => (string) $vehicle->getKey(), 'policy_number' => sprintf('POL-2026-%03d', ++$number),
                    'policy_type' => $type, 'provider' => $provider,
                    'issue_date' => now()->subDays(365 - $daysLeft), 'expiry_date' => now()->addDays($daysLeft),
                    'coverage_amount' => $cover, 'premium_amount' => $premium,
                    'status' => InsurancePolicy::STATUS_ACTIVE, 'notified_windows' => [],
                    'created_by' => (string) $this->manager->getKey(),
                ]);
            }
        }
    }
}
