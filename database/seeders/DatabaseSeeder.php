<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Models\AuditLog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * FleetCare — Database Seeder
 *
 * Seeds realistic demo data into MongoDB for development and testing.
 * Run with: php artisan db:seed
 *
 * WARNING: This seeder is destructive — it deletes all existing records
 * in the collections it touches.  Never run on production without review.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('🚛  FleetCare seeder starting …');

        // Order matters for referential integrity in seeders
        $this->call([
            UserSeeder::class,
            VehicleSeeder::class,
            DriverSeeder::class,
            TripSeeder::class,
            WorkOrderSeeder::class,
            FuelLogSeeder::class,
        ]);

        $this->command->info('✅  FleetCare demo data seeded successfully.');
    }
}


// ---------------------------------------------------------------------------
// UserSeeder
// ---------------------------------------------------------------------------

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('   Seeding users…');

        $users = [
            [
                'name'       => 'System Administrator',
                'email'      => 'admin@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_SUPER_ADMIN,
                'department' => 'IT',
                'is_active'  => true,
            ],
            [
                'name'       => 'Rafiq Hossain',
                'email'      => 'fleet.manager@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_FLEET_MANAGER,
                'department' => 'Admin & Fleet',
                'is_active'  => true,
            ],
            [
                'name'       => 'Nasreen Sultana',
                'email'      => 'finance@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_FINANCE,
                'department' => 'Finance',
                'is_active'  => true,
            ],
            [
                'name'       => 'Karim Uddin',
                'email'      => 'maintenance@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_MAINTENANCE_STAFF,
                'department' => 'Workshop',
                'is_active'  => true,
            ],
            [
                'name'       => 'Mohammad Alam',
                'email'      => 'driver1@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_DRIVER,
                'department' => 'Admin & Fleet',
                'is_active'  => true,
            ],
            [
                'name'       => 'Sumon Chandra',
                'email'      => 'driver2@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_DRIVER,
                'department' => 'Admin & Fleet',
                'is_active'  => true,
            ],

            // Client account
            [
                'name'       => 'Samantha',
                'email'      => 'client1@fleetcare.app',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_CLIENT,
                'department' => 'Client',
                'is_active'  => true,
            ],
        ];

        foreach ($users as $userData) {
            User::updateOrCreate(
                ['email' => $userData['email']],
                $userData
            );
        }

        $this->command->line('   Users seeded: ' . count($users));
    }
}



// ---------------------------------------------------------------------------
// VehicleSeeder
// ---------------------------------------------------------------------------
class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        Vehicle::truncate();
        $this->command->info('   Seeding vehicles…');

        $vehicles = [
            [
                'plate_number'        => 'DHAKA-KA-11-1234',
                'engine_number'       => 'ENG-2021-A001',
                'chassis_number'      => 'CHS-2021-A001',
                'make'                => 'Toyota',
                'model'               => 'HiAce',
                'year'                => 2021,
                'department'          => 'Admin & Fleet',
                'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
                'fuel_type'           => 'CNG',
                'odometer_km'         => 48_500.0,
                'fuel_capacity_l'     => 45.0,
                'insurance_expiry'    => now()->addMonths(8),
                'registration_expiry' => now()->addMonths(14),
                'last_service_km'     => 40_000.0,
                'next_service_km'     => 50_000.0,
            ],
            [
                'plate_number'        => 'DHAKA-KA-11-5678',
                'engine_number'       => 'ENG-2020-B002',
                'chassis_number'      => 'CHS-2020-B002',
                'make'                => 'Mitsubishi',
                'model'               => 'Pajero',
                'year'                => 2020,
                'department'          => 'Executive',
                'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
                'fuel_type'           => 'Diesel',
                'odometer_km'         => 72_300.0,
                'fuel_capacity_l'     => 60.0,
                'insurance_expiry'    => now()->addDays(20), // expiring soon!
                'registration_expiry' => now()->addMonths(6),
                'last_service_km'     => 70_000.0,
                'next_service_km'     => 80_000.0,
            ],
            [
                'plate_number'        => 'DHAKA-KA-11-9999',
                'engine_number'       => 'ENG-2019-C003',
                'chassis_number'      => 'CHS-2019-C003',
                'make'                => 'Tata',
                'model'               => 'Ace',
                'year'                => 2019,
                'department'          => 'Logistics',
                'lifecycle_state'     => Vehicle::LIFECYCLE_IN_MAINTENANCE,
                'fuel_type'           => 'Diesel',
                'odometer_km'         => 95_200.0,
                'fuel_capacity_l'     => 50.0,
                'insurance_expiry'    => now()->subDays(5), // EXPIRED
                'registration_expiry' => now()->addMonths(3),
                'last_service_km'     => 85_000.0,
                'next_service_km'     => 95_000.0, // threshold already crossed
            ],
            [
                'plate_number'        => 'DHAKA-KA-22-3456',
                'engine_number'       => 'ENG-2022-D004',
                'chassis_number'      => 'CHS-2022-D004',
                'make'                => 'Toyota',
                'model'               => 'Land Cruiser',
                'year'                => 2022,
                'department'          => 'Field Operations',
                'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
                'fuel_type'           => 'Diesel',
                'odometer_km'         => 25_100.0,
                'fuel_capacity_l'     => 87.0,
                'insurance_expiry'    => now()->addMonths(18),
                'registration_expiry' => now()->addMonths(22),
                'last_service_km'     => 20_000.0,
                'next_service_km'     => 30_000.0,
            ],
        ];

        foreach ($vehicles as $v) {
            Vehicle::create($v);
        }

        $this->command->line('   Vehicles seeded: ' . count($vehicles));
    }
}


// ---------------------------------------------------------------------------
// DriverSeeder
// ---------------------------------------------------------------------------
class DriverSeeder extends Seeder
{
    public function run(): void
    {
        Driver::truncate();
        $this->command->info('   Seeding drivers…');

        $driver1User = User::where('email', 'driver1@fleetcare.app')->first();
        $driver2User = User::where('email', 'driver2@fleetcare.app')->first();

        $drivers = [
            [
                'user_id'                  => (string) $driver1User->getKey(),
                'employee_id'              => 'EMP-DRV-001',
                'NID'                      => '1234567890123',
                'license_number'           => 'LIC-DHA-2019-001',
                'license_class'            => 'B',
                'license_expiry'           => now()->addMonths(14),
                'medical_clearance_expiry' => now()->addMonths(6),
                'blood_group'              => 'O+',
                'contact_phone'            => '+8801711111111',
                'emergency_contact_name'   => 'Fatema Begum',
                'emergency_contact_phone'  => '+8801811111112',
                'status'                   => Driver::STATUS_ACTIVE,
            ],
            [
                'user_id'                  => (string) $driver2User->getKey(),
                'employee_id'              => 'EMP-DRV-002',
                'NID'                      => '9876543210987',
                'license_number'           => 'LIC-DHA-2018-055',
                'license_class'            => 'C',
                'license_expiry'           => now()->addDays(15), // expiring soon!
                'medical_clearance_expiry' => now()->addMonths(2),
                'blood_group'              => 'A+',
                'contact_phone'            => '+8801722222222',
                'emergency_contact_name'   => 'Renu Das',
                'emergency_contact_phone'  => '+8801922222223',
                'status'                   => Driver::STATUS_ACTIVE,
            ],
        ];

        foreach ($drivers as $d) {
            Driver::create($d);
        }

        $this->command->line('   Drivers seeded: ' . count($drivers));
    }
}


// ---------------------------------------------------------------------------
// TripSeeder
// ---------------------------------------------------------------------------
class TripSeeder extends Seeder
{
    public function run(): void
    {
        Trip::truncate();
        $this->command->info('   Seeding trips…');

        $vehicle1 = Vehicle::where('plate_number', 'DHAKA-KA-11-1234')->first();
        $vehicle2 = Vehicle::where('plate_number', 'DHAKA-KA-11-5678')->first();
        $driver1  = Driver::where('employee_id', 'EMP-DRV-001')->first();
        $driver2  = Driver::where('employee_id', 'EMP-DRV-002')->first();
        $manager  = User::where('email', 'fleet.manager@fleetcare.app')->first();

        if (! $vehicle1 || ! $driver1) {
            $this->command->warn('   Skipping TripSeeder — vehicles/drivers not seeded.');
            return;
        }

        $trips = [
            // Completed trip
            [
                'vehicle_id'         => (string) $vehicle1->getKey(),
                'driver_id'          => (string) $driver1->getKey(),
                'status'             => Trip::STATUS_COMPLETED,
                'route_details'      => [
                    'origin'      => 'Head Office, Dhaka',
                    'destination' => 'Chittagong Port',
                    'distance_km' => 262.5,
                ],
                'scheduled_time'     => now()->subDays(5)->setTime(8, 0),
                'actual_start_time'  => now()->subDays(5)->setTime(8, 15),
                'actual_end_time'    => now()->subDays(4)->setTime(16, 30),
                'start_odometer_km'  => 46_000.0,
                'end_odometer_km'    => 48_262.5,
                'cost_components'    => [
                    'fuel_cost' => 1800.0,
                    'toll_cost' => 150.0,
                    'misc_cost' => 50.0,
                    'total'     => 2000.0,
                ],
                'purpose'            => 'Goods delivery — Chittagong customs pickup',
                'authorized_by'      => (string) $manager->getKey(),
            ],
            // Scheduled (future) trip
            [
                'vehicle_id'         => (string) $vehicle2->getKey(),
                'driver_id'          => (string) $driver2->getKey(),
                'status'             => Trip::STATUS_SCHEDULED,
                'route_details'      => [
                    'origin'      => 'Head Office, Dhaka',
                    'destination' => 'Hazrat Shahjalal International Airport',
                    'distance_km' => 25.0,
                ],
                'scheduled_time'     => now()->addDays(2)->setTime(10, 0),
                'purpose'            => 'Executive airport transfer — Director arrival',
                'authorized_by'      => (string) $manager->getKey(),
                'cost_components'    => [],
            ],
        ];

        foreach ($trips as $t) {
            Trip::create($t);
        }

        $this->command->line('   Trips seeded: ' . count($trips));
    }
}


// ---------------------------------------------------------------------------
// WorkOrderSeeder
// ---------------------------------------------------------------------------
class WorkOrderSeeder extends Seeder
{
    public function run(): void
    {
        WorkOrder::truncate();
        $this->command->info('   Seeding work orders…');

        $vehicle3  = Vehicle::where('plate_number', 'DHAKA-KA-11-9999')->first();
        $manager   = User::where('email', 'fleet.manager@fleetcare.app')->first();
        $mechanic  = User::where('email', 'maintenance@fleetcare.app')->first();

        if (! $vehicle3) {
            $this->command->warn('   Skipping WorkOrderSeeder — target vehicle not found.');
            return;
        }

        WorkOrder::create([
            'vehicle_id'          => (string) $vehicle3->getKey(),
            'requested_by'        => (string) $manager->getKey(),
            'approved_by'         => (string) $mechanic->getKey(),
            'scope'               => WorkOrder::SCOPE_CORRECTIVE,
            'description'         => 'Engine oil leak detected. Replace gasket and oil seals.',
            'parts_consumed'      => [
                ['part_name' => 'Engine Gasket Set', 'qty' => 1, 'unit_cost' => 2500.0],
                ['part_name' => 'Oil Seal (rear)',   'qty' => 2, 'unit_cost' => 350.0],
                ['part_name' => 'Engine Oil 15W40',  'qty' => 5, 'unit_cost' => 420.0],
            ],
            'labor_cost'          => 1500.0,
            'cost'                => 2500.0 + 700.0 + 2100.0 + 1500.0, // 6800
            'status'              => WorkOrder::STATUS_IN_PROGRESS,
            'scheduled_date'      => now()->subDays(2),
            'odometer_at_service' => 95_200.0,
        ]);

        $this->command->line('   Work orders seeded: 1');
    }
}


// ---------------------------------------------------------------------------
// FuelLogSeeder
// ---------------------------------------------------------------------------
class FuelLogSeeder extends Seeder
{
    public function run(): void
    {
        FuelLog::truncate();
        $this->command->info('   Seeding fuel logs…');

        $vehicle1 = Vehicle::where('plate_number', 'DHAKA-KA-11-1234')->first();
        $driver1  = Driver::where('employee_id', 'EMP-DRV-001')->first();

        if (! $vehicle1 || ! $driver1) {
            $this->command->warn('   Skipping FuelLogSeeder — dependencies missing.');
            return;
        }

        $logs = [
            [
                'vehicle_id'        => (string) $vehicle1->getKey(),
                'driver_id'         => (string) $driver1->getKey(),
                'litres_filled'     => 40.0,
                'cost_per_litre'    => 115.0,
                'total_cost'        => 4600.0,
                'odometer_km'       => 44_200.0,
                'fuel_station'      => 'Padma CNG, Mirpur',
                'payment_method'    => 'Fleet Card',
                'receipt_reference' => 'RCP-2024-001',
                'filled_at'         => now()->subDays(10),
            ],
            [
                'vehicle_id'        => (string) $vehicle1->getKey(),
                'driver_id'         => (string) $driver1->getKey(),
                'litres_filled'     => 38.5,
                'cost_per_litre'    => 115.0,
                'total_cost'        => 4427.5,
                'odometer_km'       => 46_000.0,
                'fuel_station'      => 'Meghna CNG, Tejgaon',
                'payment_method'    => 'Fleet Card',
                'receipt_reference' => 'RCP-2024-002',
                'filled_at'         => now()->subDays(5),
            ],
            [
                'vehicle_id'        => (string) $vehicle1->getKey(),
                'driver_id'         => (string) $driver1->getKey(),
                'litres_filled'     => 42.0,
                'cost_per_litre'    => 115.0,
                'total_cost'        => 4830.0,
                'odometer_km'       => 48_262.5,
                'fuel_station'      => 'Padma CNG, Chittagong',
                'payment_method'    => 'Cash',
                'receipt_reference' => 'RCP-2024-003',
                'filled_at'         => now()->subDays(1),
            ],
        ];

        foreach ($logs as $log) {
            FuelLog::create($log);
        }

        $this->command->line('   Fuel logs seeded: ' . count($logs));
    }
}

