<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

/**
 * FleetCare — fixtures for Motiur Rahman Mim's features (7, 8, 13, 16, 17).
 *
 * Seeds the teammate-owned collections those features read from:
 * vehicles, drivers, trips, work_orders, insurance_policies, telematics_events.
 *
 * Safe to run at any time:
 *  - A collection is seeded only when it is completely empty. Existing
 *    teammate data is never modified, deleted or duplicated.
 *  - When a parent collection already has data (for example vehicles), the
 *    child documents seeded here (for example trips) point at those existing
 *    _ids, so references stay valid.
 *  - _ids are deterministic: "6d6f7469" ("moti" in hex) + a two-digit
 *    collection tag + a sequence number. Vehicle #1 is always
 *    ObjectId("6d6f7469a100000000000001").
 *  - Dates are relative to the moment the seeder runs, so expiry alerts and
 *    "last 30 days" reports always have data.
 *
 * Scenario baked into the data (for Features 13, 16 and 17):
 *  - Driver 1 (Mohammad Alam): on time, almost no telematics events  → high score
 *  - Driver 2 (Sumon Chandra): one late trip, a few medium events     → mid score
 *  - Driver 3 (Abdul Kader):   late trips, many high-severity events  → below 60
 *  - Driver 4 (Rina Akter):    new driver, two short trips            → little history
 *  - Vehicle 2 insurance expires in 22 days, vehicle 3 insurance has expired,
 *    vehicle 5 is in the workshop after a collision.
 *
 * Run: php artisan db:seed --class=MotiurFeatureSeeder
 */
class MotiurFeatureSeeder extends Seeder
{
    private const CONNECTION = 'mongodb';

    private const ID_PREFIX = '6d6f7469';

    private const COLLECTION_TAGS = [
        'vehicles'           => 'a1',
        'drivers'            => 'a2',
        'trips'              => 'a3',
        'work_orders'        => 'a4',
        'insurance_policies' => 'a5',
        'telematics_events'  => 'a6',
    ];

    /** Days from now until each vehicle's insurance expires (negative = already expired). */
    private const INSURANCE_EXPIRY_DAYS = [210, 22, -9, 300, 95];

    /** [km per litre, pump price BDT per litre] for each vehicle, used to cost trips. */
    private const VEHICLE_ECONOMY = [
        [9.0, 109.0],   // HiAce, diesel
        [10.5, 109.0],  // L200, diesel
        [5.8, 109.0],   // NPR truck, diesel
        [14.0, 126.0],  // Axio, octane
        [10.0, 126.0],  // Noah, octane
    ];

    /** Peak g-force recorded for braking, acceleration and cornering events. */
    private const G_FORCE_BY_SEVERITY = ['low' => 0.32, 'medium' => 0.45, 'high' => 0.61];

    private Carbon $now;

    /** @var array<string, bool> collection name => whether this run inserted into it */
    private array $inserted = [];

    public function run(): void
    {
        $this->now = Carbon::now();
        $this->command?->info('FleetCare: seeding Motiur feature fixtures (empty collections only)');

        // Login accounts created by the shared UserSeeder. Fixtures still seed
        // without them; the ids are simply left null.
        $managerId     = $this->userIdByEmail('fleet.manager@fleetcare.app');
        $driverUserIds = [
            $this->userIdByEmail('driver1@fleetcare.app'),
            $this->userIdByEmail('driver2@fleetcare.app'),
        ];

        $vehicles   = $this->vehicleFixtures();
        $vehicleIds = $this->seedIfEmpty('vehicles', $vehicles);

        $driverIds = $this->seedIfEmpty('drivers', $this->driverFixtures($driverUserIds));

        if ($this->inserted['drivers'] && in_array(null, $driverUserIds, true)) {
            $this->command?->warn('  driver1@/driver2@fleetcare.app users not found: seeded drivers 1-2 have no login account.');
        }

        $trips = $this->tripFixtures($vehicles, $vehicleIds, $driverIds, $managerId);
        $this->seedIfEmpty('trips', $trips);

        $this->seedIfEmpty('work_orders', $this->workOrderFixtures($vehicleIds, $managerId));
        $this->seedIfEmpty('insurance_policies', $this->insurancePolicyFixtures($vehicleIds));
        $this->seedIfEmpty('telematics_events', $this->telematicsEventFixtures($vehicles, $trips));

        $this->command?->info('Done. Fixture _ids start with '.self::ID_PREFIX.' ("moti").');
    }

    // -----------------------------------------------------------------------
    // vehicles
    // -----------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function vehicleFixtures(): array
    {
        $vehicles = [
            [
                'plate_number'         => 'DHAKA-METRO-CHA-14-2201',
                'engine_number'        => 'ENG-1KD-210554',
                'chassis_number'       => 'CHS-KDH201-0087741',
                'make'                 => 'Toyota',
                'model'                => 'HiAce',
                'year'                 => 2021,
                'vehicle_type'         => 'Van',
                'department'           => 'Logistics & Transport',
                'lifecycle_state'      => 'Active',
                'fuel_type'            => 'Diesel',
                'odometer_km'          => 61_240.0,
                'fuel_capacity_l'      => 70.0,
                'last_service_km'      => 59_880.0,
                'next_service_km'      => 69_880.0,
                'registration_days'    => 330,
                'telematics_device_id' => 'TMX-2201',
            ],
            [
                'plate_number'         => 'DHAKA-METRO-THA-11-4587',
                'engine_number'        => 'ENG-4D56-338120',
                'chassis_number'       => 'CHS-KB4T-0412290',
                'make'                 => 'Mitsubishi',
                'model'                => 'L200',
                'year'                 => 2020,
                'vehicle_type'         => 'Pickup',
                'department'           => 'Field Support',
                'lifecycle_state'      => 'Active',
                'fuel_type'            => 'Diesel',
                'odometer_km'          => 88_910.0,
                'fuel_capacity_l'      => 75.0,
                'last_service_km'      => 80_000.0,
                'next_service_km'      => 90_000.0,
                'registration_days'    => 150,
                'telematics_device_id' => 'TMX-4587',
            ],
            [
                'plate_number'         => 'CHATTO-METRO-TA-12-0937',
                'engine_number'        => 'ENG-4HK1-907316',
                'chassis_number'       => 'CHS-NPR75-1180452',
                'make'                 => 'Isuzu',
                'model'                => 'NPR',
                'year'                 => 2019,
                'vehicle_type'         => 'Truck',
                'department'           => 'Logistics & Transport',
                'lifecycle_state'      => 'Active',
                'fuel_type'            => 'Diesel',
                'odometer_km'          => 143_600.0,
                'fuel_capacity_l'      => 100.0,
                'last_service_km'      => 135_000.0,
                'next_service_km'      => 145_000.0,
                'registration_days'    => 60,
                'telematics_device_id' => 'TMX-0937',
            ],
            [
                'plate_number'         => 'DHAKA-METRO-GA-17-6612',
                'engine_number'        => 'ENG-1NZ-664802',
                'chassis_number'       => 'CHS-NZE161-0219937',
                'make'                 => 'Toyota',
                'model'                => 'Axio',
                'year'                 => 2022,
                'vehicle_type'         => 'Sedan',
                'department'           => 'Executive Management',
                'lifecycle_state'      => 'Active',
                'fuel_type'            => 'Octane',
                'odometer_km'          => 32_480.0,
                'fuel_capacity_l'      => 42.0,
                'last_service_km'      => 30_000.0,
                'next_service_km'      => 40_000.0,
                'registration_days'    => 420,
                'telematics_device_id' => 'TMX-6612',
            ],
            [
                'plate_number'         => 'DHAKA-METRO-CHA-15-3390',
                'engine_number'        => 'ENG-3ZR-552174',
                'chassis_number'       => 'CHS-ZRR70-0663018',
                'make'                 => 'Toyota',
                'model'                => 'Noah',
                'year'                 => 2018,
                'vehicle_type'         => 'Van',
                'department'           => 'Operations',
                'lifecycle_state'      => 'In Maintenance',
                'fuel_type'            => 'Octane',
                'odometer_km'          => 117_050.0,
                'fuel_capacity_l'      => 55.0,
                'last_service_km'      => 110_000.0,
                'next_service_km'      => 120_000.0,
                'registration_days'    => 200,
                'telematics_device_id' => 'TMX-3390',
            ],
        ];

        $documents = [];

        foreach ($vehicles as $index => $vehicle) {
            $registrationDays = $vehicle['registration_days'];
            unset($vehicle['registration_days']);

            $documents[] = ['_id' => $this->oid('vehicles', $index + 1)] + $vehicle + [
                'service_interval_km' => 10_000.0,
                'insurance_expiry'    => $this->utc($this->now->copy()->addDays(self::INSURANCE_EXPIRY_DAYS[$index])->startOfDay()),
                'registration_expiry' => $this->utc($this->now->copy()->addDays($registrationDays)),
                'acquisition_date'    => $this->utc(Carbon::create($vehicle['year'], 3, 1)),
                'lifecycle_history'   => [],
                'notes'               => null,
            ] + $this->timestamps();
        }

        // Vehicle 5 went to the workshop after the collision in work order #2.
        $documents[4]['lifecycle_history'] = [[
            'from_state'      => 'Active',
            'to_state'        => 'In Maintenance',
            'reason'          => 'Front-end collision damage; awaiting insurance survey.',
            'changed_by_id'   => null,
            'changed_by_name' => 'System',
            'timestamp'       => $this->now->copy()->subDays(2)->toIso8601String(),
        ]];

        return $documents;
    }

    // -----------------------------------------------------------------------
    // drivers
    // -----------------------------------------------------------------------

    /**
     * Drivers 1 and 2 link to the shared UserSeeder's driver logins.
     * Drivers 3 and 4 have no login; they exist for scorecard comparisons.
     *
     * @param  array{0: ?string, 1: ?string}  $userIds
     * @return list<array<string, mixed>>
     */
    private function driverFixtures(array $userIds): array
    {
        $drivers = [
            [
                'user_id'                  => $userIds[0],
                'employee_id'              => 'EMP-DRV-101',
                'first_name'               => 'Mohammad',
                'last_name'                => 'Alam',
                'NID'                      => '1990267341185',
                'license_number'           => 'LIC-DHA-2016-4471',
                'license_class'            => 'Heavy',
                'license_expiry_days'      => 1100,
                'medical_expiry_days'      => 240,
                'blood_group'              => 'O+',
                'contact_phone'            => '+8801711458210',
                'emergency_contact_name'   => 'Fatema Begum',
                'emergency_contact_phone'  => '+8801819334012',
            ],
            [
                'user_id'                  => $userIds[1],
                'employee_id'              => 'EMP-DRV-102',
                'first_name'               => 'Sumon',
                'last_name'                => 'Chandra',
                'NID'                      => '1988159204476',
                'license_number'           => 'LIC-DHA-2018-0552',
                'license_class'            => 'Medium',
                'license_expiry_days'      => 400,
                'medical_expiry_days'      => 45,
                'blood_group'              => 'A+',
                'contact_phone'            => '+8801722390145',
                'emergency_contact_name'   => 'Renu Das',
                'emergency_contact_phone'  => '+8801922640118',
            ],
            [
                'user_id'                  => null,
                'employee_id'              => 'EMP-DRV-103',
                'first_name'               => 'Abdul',
                'last_name'                => 'Kader',
                'NID'                      => '1985471230965',
                'license_number'           => 'LIC-CTG-2012-3318',
                'license_class'            => 'Heavy',
                'license_expiry_days'      => 18,
                'medical_expiry_days'      => 120,
                'blood_group'              => 'B+',
                'contact_phone'            => '+8801833572094',
                'emergency_contact_name'   => 'Halima Khatun',
                'emergency_contact_phone'  => '+8801556201733',
            ],
            [
                'user_id'                  => null,
                'employee_id'              => 'EMP-DRV-104',
                'first_name'               => 'Rina',
                'last_name'                => 'Akter',
                'NID'                      => '1996328845107',
                'license_number'           => 'LIC-DHA-2023-1094',
                'license_class'            => 'Light',
                'license_expiry_days'      => 1500,
                'medical_expiry_days'      => 300,
                'blood_group'              => 'AB+',
                'contact_phone'            => '+8801911846620',
                'emergency_contact_name'   => 'Jahanara Akter',
                'emergency_contact_phone'  => '+8801712093384',
            ],
        ];

        $documents = [];

        foreach ($drivers as $index => $driver) {
            $licenseDays = $driver['license_expiry_days'];
            $medicalDays = $driver['medical_expiry_days'];
            unset($driver['license_expiry_days'], $driver['medical_expiry_days']);

            $documents[] = ['_id' => $this->oid('drivers', $index + 1)] + $driver + [
                'license_expiry'           => $this->utc($this->now->copy()->addDays($licenseDays)),
                'medical_clearance_expiry' => $this->utc($this->now->copy()->addDays($medicalDays)),
                'status'                   => 'Active',
                'notes'                    => null,
            ] + $this->timestamps();
        }

        return $documents;
    }

    // -----------------------------------------------------------------------
    // trips
    // -----------------------------------------------------------------------

    /**
     * Trip plan columns:
     * vehicle #, driver # (0-based), status, origin, destination, distance km,
     * planned duration min, days ago (negative = future), scheduled time,
     * start delay min, actual duration min, toll BDT, misc BDT, purpose.
     *
     * @return list<array{0:int,1:int,2:string,3:string,4:string,5:float,6:int,7:int,8:string,9:int,10:int,11:float,12:float,13:string}>
     */
    private function tripPlan(): array
    {
        return [
            [0, 0, 'Completed', 'Head Office, Gulshan-2, Dhaka', 'Chattogram Port, Chattogram', 253.0, 330, 18, '06:00', 10, 320, 460.0, 300.0, 'Import consignment pickup from port customs'],
            [1, 1, 'Completed', 'Tejgaon Depot, Dhaka', 'Mymensingh Distribution Hub', 120.0, 180, 15, '07:30', 25, 230, 0.0, 150.0, 'Spare parts delivery to regional hub'],
            [2, 2, 'Completed', 'Kalurghat Industrial Area, Chattogram', 'Tejgaon Depot, Dhaka', 248.0, 360, 13, '05:00', 45, 430, 1050.0, 300.0, 'Bulk cargo transfer to central depot'],
            [3, 0, 'Completed', 'Head Office, Gulshan-2, Dhaka', 'Hazrat Shahjalal International Airport', 14.0, 45, 11, '09:00', 0, 40, 80.0, 0.0, 'Director airport drop-off'],
            [0, 1, 'Completed', 'Head Office, Gulshan-2, Dhaka', 'Padma Bridge Site Office, Mawa', 48.0, 90, 9, '08:00', 5, 85, 180.0, 0.0, 'Engineering team site visit'],
            [2, 2, 'Completed', 'Tejgaon Depot, Dhaka', 'Tea Estate Warehouse, Sreemangal', 195.0, 300, 7, '04:30', 30, 400, 600.0, 300.0, 'Packaging material delivery'],
            [1, 3, 'Completed', 'Tejgaon Depot, Dhaka', 'BSCIC Industrial Estate, Gazipur', 38.0, 90, 5, '10:00', 0, 95, 0.0, 0.0, 'Equipment return to supplier'],
            [3, 3, 'Completed', 'Head Office, Gulshan-2, Dhaka', 'Adamjee EPZ, Narayanganj', 22.0, 60, 3, '14:00', 5, 55, 45.0, 0.0, 'Client compliance audit visit'],
            [0, 0, 'In Progress', 'Head Office, Gulshan-2, Dhaka', "Cox's Bazar Field Office", 400.0, 600, 0, '', 10, 0, 0.0, 0.0, 'Quarterly field office supply run'],
            [3, 1, 'Scheduled', 'Head Office, Gulshan-2, Dhaka', 'Rajshahi Regional Office', 255.0, 390, -2, '06:00', 0, 0, 0.0, 0.0, 'Regional manager review meeting'],
            [1, 2, 'Cancelled', 'Tejgaon Depot, Dhaka', 'Khulna Distribution Point', 270.0, 420, 6, '05:30', 0, 0, 0.0, 0.0, 'Shipment to Khulna distribution point'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $vehicles
     * @param  list<string>  $vehicleIds
     * @param  list<string>  $driverIds
     * @return list<array<string, mixed>>
     */
    private function tripFixtures(array $vehicles, array $vehicleIds, array $driverIds, ?string $managerId): array
    {
        $documents = [];

        foreach ($this->tripPlan() as $index => $plan) {
            [$v, $d, $status, $origin, $destination, $km, $plannedMin, $daysAgo, $time, $delayMin, $actualMin, $toll, $misc, $purpose] = $plan;

            // An in-progress trip started four hours ago, whatever time the seeder runs.
            $scheduled = $status === 'In Progress'
                ? $this->now->copy()->subHours(4)->startOfHour()
                : $this->now->copy()->subDays($daysAgo)->setTimeFromTimeString($time);

            $started   = in_array($status, ['Completed', 'In Progress'], true);
            $completed = $status === 'Completed';
            $startedAt = $scheduled->copy()->addMinutes($delayMin);

            // Odometer readings move forward in time for each vehicle.
            $startOdometer = $completed
                ? $vehicles[$v]['odometer_km'] - ($daysAgo * 60) - $km
                : $vehicles[$v]['odometer_km'];

            [$kmPerLitre, $pricePerLitre] = self::VEHICLE_ECONOMY[$v];
            $fuelCost = round($km / $kmPerLitre * $pricePerLitre, 2);

            $documents[] = [
                '_id'                 => $this->oid('trips', $index + 1),
                'vehicle_id'          => $this->pick($vehicleIds, $v),
                'driver_id'           => $this->pick($driverIds, $d),
                'status'              => $status,
                'route_details'       => [
                    'origin'                 => $origin,
                    'destination'            => $destination,
                    'distance_km'            => $km,
                    'estimated_duration_min' => $plannedMin,
                ],
                'scheduled_time'      => $this->utc($scheduled),
                'actual_start_time'   => $started ? $this->utc($startedAt) : null,
                'actual_end_time'     => $completed ? $this->utc($startedAt->copy()->addMinutes($actualMin)) : null,
                'start_odometer_km'   => $started ? $startOdometer : null,
                'end_odometer_km'     => $completed ? $startOdometer + $km : null,
                'cost_components'     => $completed ? [
                    'fuel_cost' => $fuelCost,
                    'toll_cost' => $toll,
                    'misc_cost' => $misc,
                    'total'     => round($fuelCost + $toll + $misc, 2),
                ] : [],
                'purpose'             => $purpose,
                'authorized_by'       => $managerId,
                'telematics_log'      => [],
                'cancellation_reason' => $status === 'Cancelled' ? 'Client postponed shipment; vehicle released to pool.' : null,
                'notes'               => null,
            ] + $this->timestamps();
        }

        return $documents;
    }

    // -----------------------------------------------------------------------
    // work_orders
    // -----------------------------------------------------------------------

    /**
     * @param  list<string>  $vehicleIds
     * @return list<array<string, mixed>>
     */
    private function workOrderFixtures(array $vehicleIds, ?string $managerId): array
    {
        $orders = [
            [
                'vehicle'        => 2,
                'scope'          => 'Corrective',
                'description'    => 'Front brake pads worn below 3 mm after repeated hard braking. Replace pads and skim rotors.',
                'parts_consumed' => [
                    ['part_name' => 'Front Brake Pad Set', 'qty' => 1, 'unit_cost' => 4200.0],
                    ['part_name' => 'Brake Fluid DOT4 (1 L)', 'qty' => 1, 'unit_cost' => 950.0],
                ],
                'labor_cost'     => 2500.0,
                'estimated_cost' => 7500.0,
                'status'         => 'Completed',
                'scheduled'      => -12,
                'started'        => -12,
                'completed'      => -11,
                'odometer'       => 142_830.0,
            ],
            [
                'vehicle'        => 4,
                'scope'          => 'Emergency',
                'description'    => 'Front bumper, grille and radiator damaged in a low-speed collision on the Mohakhali flyover ramp. Awaiting insurance survey.',
                'parts_consumed' => [],
                'labor_cost'     => 0.0,
                'estimated_cost' => 38_000.0,
                'status'         => 'In Progress',
                'scheduled'      => -2,
                'started'        => -2,
                'completed'      => null,
                'odometer'       => 117_050.0,
            ],
            [
                'vehicle'        => 0,
                'scope'          => 'Preventive',
                'description'    => '60,000 km scheduled service: engine oil, oil filter, air filter and coolant top-up.',
                'parts_consumed' => [
                    ['part_name' => 'Engine Oil 15W40 (1 L)', 'qty' => 7, 'unit_cost' => 450.0],
                    ['part_name' => 'Oil Filter', 'qty' => 1, 'unit_cost' => 650.0],
                    ['part_name' => 'Air Filter', 'qty' => 1, 'unit_cost' => 1200.0],
                ],
                'labor_cost'     => 1500.0,
                'estimated_cost' => 6500.0,
                'status'         => 'Completed',
                'scheduled'      => -20,
                'started'        => -20,
                'completed'      => -20,
                'odometer'       => 59_880.0,
            ],
            [
                'vehicle'        => 1,
                'scope'          => 'Preventive',
                'description'    => 'Tyre rotation, wheel alignment and balancing.',
                'parts_consumed' => [],
                'labor_cost'     => 0.0,
                'estimated_cost' => 1800.0,
                'status'         => 'Pending Approval',
                'scheduled'      => 3,
                'started'        => null,
                'completed'      => null,
                'odometer'       => null,
            ],
        ];

        $documents = [];

        foreach ($orders as $index => $order) {
            $partsCost = array_sum(array_map(fn (array $part) => $part['qty'] * $part['unit_cost'], $order['parts_consumed']));
            $isDone    = $order['status'] === 'Completed';

            $documents[] = [
                '_id'                 => $this->oid('work_orders', $index + 1),
                'vehicle_id'          => $this->pick($vehicleIds, $order['vehicle']),
                'vendor_id'           => null,
                'requested_by'        => $managerId,
                'approved_by'         => $order['status'] === 'Pending Approval' ? null : $managerId,
                'scope'               => $order['scope'],
                'description'         => $order['description'],
                'parts_consumed'      => $order['parts_consumed'],
                'labor_cost'          => $order['labor_cost'],
                'estimated_cost'      => $order['estimated_cost'],
                'cost'                => $isDone ? $partsCost + $order['labor_cost'] : 0.0,
                'status'              => $order['status'],
                'scheduled_date'      => $this->utc($this->now->copy()->addDays($order['scheduled'])->setTime(9, 0)),
                'started_at'          => $order['started'] === null ? null : $this->utc($this->now->copy()->addDays($order['started'])->setTime(9, 30)),
                'completed_date'      => $order['completed'] === null ? null : $this->utc($this->now->copy()->addDays($order['completed'])->setTime(17, 0)),
                'odometer_at_service' => $order['odometer'],
                'invoice_reference'   => $isDone ? sprintf('INV-WO-%04d', $index + 1) : null,
                'attachments'         => [],
                'status_history'      => [],
                'notes'               => null,
            ] + $this->timestamps();
        }

        return $documents;
    }

    // -----------------------------------------------------------------------
    // insurance_policies
    // -----------------------------------------------------------------------

    /**
     * One policy per vehicle. end_date matches the vehicle fixture's insurance_expiry.
     *
     * @param  list<string>  $vehicleIds
     * @return list<array<string, mixed>>
     */
    private function insurancePolicyFixtures(array $vehicleIds): array
    {
        $policies = [
            ['Green Delta Insurance', 'GDIC/MV/2025/04417', 'Comprehensive', 38_500.0, 3_200_000.0, 10_000.0],
            ['Pragati Insurance', 'PIL/MTR/2025/11872', 'Comprehensive', 31_200.0, 2_600_000.0, 10_000.0],
            ['Reliance Insurance', 'RIL/CV/2024/00931', 'Third Party', 6_800.0, 500_000.0, 0.0],
            ['Sadharan Bima Corporation', 'SBC/PV/2025/22604', 'Comprehensive', 29_900.0, 2_450_000.0, 5_000.0],
            ['Eastern Insurance', 'EIC/MV/2025/07150', 'Comprehensive', 27_400.0, 1_900_000.0, 10_000.0],
        ];

        $documents = [];

        foreach ($policies as $index => [$provider, $policyNumber, $coverage, $premium, $sumInsured, $deductible]) {
            $endDate = $this->now->copy()->addDays(self::INSURANCE_EXPIRY_DAYS[$index])->startOfDay();

            $documents[] = [
                '_id'             => $this->oid('insurance_policies', $index + 1),
                'vehicle_id'      => $this->pick($vehicleIds, $index),
                'provider'        => $provider,
                'policy_number'   => $policyNumber,
                'coverage_type'   => $coverage,
                'premium_bdt'     => $premium,
                'sum_insured_bdt' => $sumInsured,
                'deductible_bdt'  => $deductible,
                'start_date'      => $this->utc($endDate->copy()->subYear()),
                'end_date'        => $this->utc($endDate),
                'status'          => $endDate->isPast() ? 'Expired' : 'Active',
                'claims'          => [],
            ] + $this->timestamps();
        }

        return $documents;
    }

    // -----------------------------------------------------------------------
    // telematics_events
    // -----------------------------------------------------------------------

    /**
     * Event columns: trip # (0-based, from tripPlan), event type, severity,
     * minutes after trip start, speed km/h, speed limit km/h, latitude,
     * longitude, idle seconds.
     *
     * @param  list<array<string, mixed>>  $vehicles
     * @param  list<array<string, mixed>>  $trips
     * @return list<array<string, mixed>>
     */
    private function telematicsEventFixtures(array $vehicles, array $trips): array
    {
        $events = [
            // Driver 1, Mohammad Alam: one minor event per trip at most
            [0, 'speeding', 'low', 140, 88.0, 80.0, 23.4607, 91.1809, null],
            [8, 'harsh_braking', 'low', 95, 54.0, 80.0, 23.2210, 91.3130, null],

            // Driver 2, Sumon Chandra: a few medium events
            [1, 'harsh_braking', 'medium', 70, 62.0, 60.0, 24.0000, 90.4167, null],
            [1, 'speeding', 'medium', 150, 96.0, 80.0, 24.3769, 90.3790, null],
            [4, 'harsh_acceleration', 'low', 30, 41.0, 80.0, 23.6510, 90.3940, null],

            // Driver 3, Abdul Kader: frequent high-severity events
            [2, 'speeding', 'high', 55, 112.0, 80.0, 22.6167, 91.6667, null],
            [2, 'harsh_braking', 'high', 120, 71.0, 80.0, 23.0159, 91.3976, null],
            [2, 'sharp_cornering', 'medium', 210, 58.0, 60.0, 23.2210, 91.3130, null],
            [2, 'harsh_acceleration', 'medium', 330, 38.0, 50.0, 23.5310, 90.7210, null],
            [2, 'harsh_braking', 'medium', 400, 44.0, 50.0, 23.7030, 90.5180, null],
            [5, 'speeding', 'high', 90, 105.0, 80.0, 24.0500, 90.9760, null],
            [5, 'excessive_idle', 'medium', 180, 0.0, null, 24.2830, 91.4500, 1500],
            [5, 'harsh_braking', 'high', 260, 66.0, 80.0, 24.3100, 91.7300, null],

            // Driver 4, Rina Akter: new driver, one idle event
            [6, 'excessive_idle', 'low', 40, 0.0, null, 23.8915, 90.4023, 600],
        ];

        $tripPlan  = $this->tripPlan();
        $linkTrips = $this->inserted['trips'] ?? false;
        $documents = [];

        foreach ($events as $index => [$t, $type, $severity, $minute, $speed, $limit, $lat, $lng, $idleSeconds]) {
            $trip       = $trips[$t];
            $recordedAt = Carbon::instance($trip['actual_start_time']->toDateTime())->addMinutes($minute);

            $documents[] = [
                '_id'               => $this->oid('telematics_events', $index + 1),
                'vehicle_id'        => $trip['vehicle_id'],
                'driver_id'         => $trip['driver_id'],
                // Only link to a trip this run inserted; otherwise the id would not exist.
                'trip_id'           => $linkTrips ? (string) $trip['_id'] : null,
                'device_id'         => $vehicles[$tripPlan[$t][0]]['telematics_device_id'],
                'event_type'        => $type,
                'severity'          => $severity,
                'speed_kmh'         => $speed,
                'speed_limit_kmh'   => $limit,
                'g_force'           => in_array($type, ['harsh_braking', 'harsh_acceleration', 'sharp_cornering'], true)
                    ? self::G_FORCE_BY_SEVERITY[$severity]
                    : null,
                'idle_duration_sec' => $idleSeconds,
                'latitude'          => $lat,
                'longitude'         => $lng,
                'recorded_at'       => $this->utc($recordedAt),
                'created_at'        => $this->utc($recordedAt),
            ];
        }

        return $documents;
    }

    // -----------------------------------------------------------------------
    // helpers
    // -----------------------------------------------------------------------

    /**
     * Insert $documents only if $collection is empty.
     *
     * Returns the string _ids that dependent fixtures should reference: the
     * ones just inserted, or existing ones when the collection already had data.
     *
     * @param  list<array<string, mixed>>  $documents
     * @return list<string>
     */
    private function seedIfEmpty(string $collection, array $documents): array
    {
        $connection = DB::connection(self::CONNECTION);
        $existing   = $connection->table($collection)->count();

        if ($existing > 0) {
            $this->inserted[$collection] = false;
            $this->command?->warn(sprintf('  %-18s skipped (%d existing documents kept)', $collection, $existing));

            return $connection->table($collection)
                ->orderBy('_id')
                ->limit(count($documents))
                ->get()
                ->map(fn (array|object $document) => $this->idOf($document))
                ->values()
                ->all();
        }

        $connection->table($collection)->insert($documents);
        $this->inserted[$collection] = true;
        $this->command?->info(sprintf('  %-18s inserted %d documents', $collection, count($documents)));

        return array_map(fn (array $document) => (string) $document['_id'], $documents);
    }

    private function userIdByEmail(string $email): ?string
    {
        $user = DB::connection(self::CONNECTION)->table('users')->where('email', $email)->first();

        return $user === null ? null : $this->idOf($user);
    }

    /**
     * laravel-mongodb 4.x returns arrays keyed "_id"; 5.x returns objects keyed "id".
     */
    private function idOf(array|object $document): string
    {
        $document = (array) $document;

        return (string) ($document['_id'] ?? $document['id']);
    }

    /** Deterministic ObjectId: "moti" prefix + collection tag + 14-hex-digit sequence. */
    private function oid(string $collection, int $sequence): ObjectId
    {
        return new ObjectId(self::ID_PREFIX.self::COLLECTION_TAGS[$collection].sprintf('%014x', $sequence));
    }

    /** Wrap around when an existing collection has fewer documents than the fixtures expect. */
    private function pick(array $ids, int $index): string
    {
        return $ids[$index % count($ids)];
    }

    private function utc(Carbon $moment): UTCDateTime
    {
        return new UTCDateTime($moment);
    }

    /** @return array{created_at: UTCDateTime, updated_at: UTCDateTime} */
    private function timestamps(): array
    {
        return [
            'created_at' => $this->utc($this->now),
            'updated_at' => $this->utc($this->now),
        ];
    }
}
