<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::truncate();
        Vehicle::truncate();
        Driver::truncate();
        Trip::truncate();
        WorkOrder::truncate();
        FuelLog::truncate();

        // 1. Users
        $admin = User::create([
            'name'       => 'System Administrator',
            'email'      => 'admin@fleetcare.app',
            'password'   => Hash::make('password'),
            'role'       => User::ROLE_SUPER_ADMIN,
            'department' => 'IT',
            'is_active'  => true,
        ]);

        $manager = User::create([
            'name'       => 'Rafiq Hossain',
            'email'      => 'fleet.manager@fleetcare.app',
            'password'   => Hash::make('password'),
            'role'       => User::ROLE_FLEET_MANAGER,
            'department' => 'Admin & Fleet',
            'is_active'  => true,
        ]);

        $driverUser1 = User::create([
            'name'       => 'Mohammad Alam',
            'email'      => 'driver1@fleetcare.app',
            'password'   => Hash::make('password'),
            'role'       => User::ROLE_DRIVER,
            'department' => 'Admin & Fleet',
            'is_active'  => true,
        ]);

        // 2. Vehicles
        $vehicle1 = Vehicle::create([
            'plate_number'        => 'DHAKA-KA-11-1234',
            'engine_number'       => 'ENG-2021-A001',
            'chassis_number'      => 'CHS-2021-A001',
            'make'                => 'Toyota',
            'model'               => 'HiAce',
            'year'                => 2021,
            'department'          => 'Admin & Fleet',
            'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
            'fuel_type'           => 'CNG',
            'odometer_km'         => 48500.0,
            'fuel_capacity_l'     => 45.0,
            'insurance_expiry'    => now()->addMonths(8),
            'registration_expiry' => now()->addMonths(14),
            'last_service_km'     => 40000.0,
            'next_service_km'     => 50000.0,
        ]);

        $vehicle2 = Vehicle::create([
            'plate_number'        => 'DHAKA-KA-11-5678',
            'engine_number'       => 'ENG-2020-B002',
            'chassis_number'      => 'CHS-2020-B002',
            'make'                => 'Mitsubishi',
            'model'               => 'Pajero',
            'year'                => 2020,
            'department'          => 'Executive',
            'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
            'fuel_type'           => 'Diesel',
            'odometer_km'         => 72300.0,
            'fuel_capacity_l'     => 60.0,
            'insurance_expiry'    => now()->addDays(20),
            'registration_expiry' => now()->addMonths(6),
            'last_service_km'     => 70000.0,
            'next_service_km'     => 80000.0,
        ]);

        // 3. Driver profile
        $driver1 = Driver::create([
            'user_id'                  => (string) $driverUser1->getKey(),
            'employee_id'              => 'EMP-DRV-001',
            'NID'                      => '1234567890123',
            'license_number'           => 'LIC-DHA-2019-001',
            'license_class'            => 'B',
            'license_expiry'           => now()->addMonths(14),
            'medical_clearance_expiry' => now()->addMonths(6),
            'blood_group'              => 'O+',
            'contact_phone'            => '+8801711111111',
            'status'                   => Driver::STATUS_ACTIVE,
        ]);

        // 4. Trip
        Trip::create([
            'vehicle_id'        => (string) $vehicle1->getKey(),
            'driver_id'         => (string) $driver1->getKey(),
            'status'            => Trip::STATUS_COMPLETED,
            'route_details'     => [
                'origin'      => 'Head Office, Dhaka',
                'destination' => 'Chittagong Port',
                'distance_km' => 262.5,
            ],
            'scheduled_time'    => now()->subDays(5)->setTime(8, 0),
            'actual_start_time' => now()->subDays(5)->setTime(8, 15),
            'actual_end_time'   => now()->subDays(4)->setTime(16, 30),
            'start_odometer_km' => 46000.0,
            'end_odometer_km'   => 48262.5,
            'cost_components'   => [
                'fuel_cost' => 1800.0,
                'toll_cost' => 150.0,
                'misc_cost' => 50.0,
                'total'     => 2000.0,
            ],
            'purpose'           => 'Customs pickup',
            'authorized_by'     => (string) $manager->getKey(),
        ]);

        // 5. Fuel log
        FuelLog::create([
            'vehicle_id'        => (string) $vehicle1->getKey(),
            'driver_id'         => (string) $driver1->getKey(),
            'litres_filled'     => 40.0,
            'cost_per_litre'    => 115.0,
            'total_cost'        => 4600.0,
            'odometer_km'       => 44200.0,
            'fuel_station'      => 'Padma CNG, Mirpur',
            'payment_method'    => 'Fleet Card',
            'filled_at'         => now()->subDays(10),
        ]);
    }
}

