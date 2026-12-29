<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\DriverDocument;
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
        DriverDocument::truncate();
        Trip::truncate();
        WorkOrder::truncate();
        FuelLog::truncate();

        // 1. Users & Administrators
        $admin = User::create([
            'name'       => 'System Administrator',
            'email'      => 'admin@fleetcare.app',
            'password'   => Hash::make('password'),
            'role'       => User::ROLE_SUPER_ADMIN,
            'department' => 'IT & Security',
            'is_active'  => true,
        ]);

        $manager = User::create([
            'name'       => 'Rafiq Hossain',
            'email'      => 'fleet.manager@fleetcare.app',
            'password'   => Hash::make('password'),
            'role'       => User::ROLE_FLEET_MANAGER,
            'department' => 'Logistics & Transport',
            'is_active'  => true,
        ]);

        $driverUser1 = User::create([
            'name'       => 'Mohammad Alam',
            'email'      => 'driver1@fleetcare.app',
            'password'   => Hash::make('password'),
            'role'       => User::ROLE_DRIVER,
            'department' => 'Logistics & Transport',
            'is_active'  => true,
        ]);

        // Finance demo user (RBAC: read-only access to finance forms)
        $financeUser = User::firstOrCreate(
            ['email' => 'finance@fleetcare.app'],
            [
                'name'       => 'Nadia Karim',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_FINANCE,
                'department' => 'Finance & Audit',
                'is_active'  => true,
            ]
        );

        // Client demo user (RBAC: bookings portal access only)
        $clientUser = User::firstOrCreate(
            ['email' => 'client@fleetcare.app'],
            [
                'name'       => 'Demo Client',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_CLIENT,
                'department' => 'Operations',
                'is_active'  => true,
            ]
        );

        // Maintenance staff demo user (RBAC: operational work order access)
        $maintenanceUser = User::firstOrCreate(
            ['email' => 'maintenance@fleetcare.app'],
            [
                'name'       => 'Kamal Uddin',
                'password'   => Hash::make('password'),
                'role'       => User::ROLE_MAINTENANCE_STAFF,
                'department' => 'Operations',
                'is_active'  => true,
            ]
        );

        // ===================================================================
        // 2. Feature 1: Fleet Vehicles Across Full Lifecycle States
        // ===================================================================

        // Vehicle A: Active Toyota HiAce (Dispatch Eligible)
        $vehicle1 = Vehicle::create([
            'plate_number'        => 'DHA-GA-11-1234',
            'engine_number'       => 'ENG-2021-TOY-8921',
            'chassis_number'      => 'CHS-2021-JT71-4891',
            'make'                => 'Toyota',
            'model'               => 'HiAce Super GL',
            'year'                => 2022,
            'vehicle_type'        => 'Van',
            'department'          => 'Logistics & Transport',
            'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
            'lifecycle_history'   => [
                [
                    'from_state'      => 'Initial Registration',
                    'to_state'        => 'Active',
                    'reason'          => 'New fleet asset acquisition and road inspection clearance',
                    'changed_by_name' => 'Rafiq Hossain',
                    'changed_by_id'   => (string) $manager->getKey(),
                    'timestamp'       => now()->subMonths(6)->toIso8601String(),
                ]
            ],
            'fuel_type'           => 'CNG',
            'odometer_km'         => 48500.0,
            'fuel_capacity_l'     => 65.0,
            'insurance_expiry'    => now()->addMonths(8),
            'registration_expiry' => now()->addMonths(14),
            'last_service_km'     => 40000.0,
            'next_service_km'     => 50000.0,
            'acquisition_date'    => now()->subMonths(6),
            'status_notes'        => 'Operational in regular pool',
        ]);

        // Vehicle B: Active Mitsubishi Pajero (Executive SUV)
        $vehicle2 = Vehicle::create([
            'plate_number'        => 'DHA-GHA-11-5678',
            'engine_number'       => 'ENG-2020-MIT-3019',
            'chassis_number'      => 'CHS-2020-PJ90-1102',
            'make'                => 'Mitsubishi',
            'model'               => 'Pajero Sport',
            'year'                => 2021,
            'vehicle_type'        => 'SUV',
            'department'          => 'Executive Management',
            'lifecycle_state'     => Vehicle::LIFECYCLE_ACTIVE,
            'lifecycle_history'   => [
                [
                    'from_state'      => 'Initial Registration',
                    'to_state'        => 'Active',
                    'reason'          => 'Executive pool assignment',
                    'changed_by_name' => 'Rafiq Hossain',
                    'changed_by_id'   => (string) $manager->getKey(),
                    'timestamp'       => now()->subMonths(10)->toIso8601String(),
                ]
            ],
            'fuel_type'           => 'Octane',
            'odometer_km'         => 32100.0,
            'fuel_capacity_l'     => 68.0,
            'insurance_expiry'    => now()->addMonths(5),
            'registration_expiry' => now()->addMonths(11),
            'last_service_km'     => 30000.0,
            'next_service_km'     => 40000.0,
            'acquisition_date'    => now()->subMonths(10),
            'status_notes'        => 'Executive vehicle VIP service ready',
        ]);

        // Vehicle C: In Maintenance (Dispatch Blocked by Feature 1)
        $vehicle3 = Vehicle::create([
            'plate_number'        => 'DHA-TA-14-9988',
            'engine_number'       => 'ENG-2019-TAT-1192',
            'chassis_number'      => 'CHS-2019-TT32-9011',
            'make'                => 'Tata',
            'model'               => 'Ultra Cargo Truck',
            'year'                => 2020,
            'vehicle_type'        => 'Truck',
            'department'          => 'Logistics & Transport',
            'lifecycle_state'     => Vehicle::LIFECYCLE_IN_MAINTENANCE,
            'lifecycle_history'   => [
                [
                    'from_state'      => 'Initial Registration',
                    'to_state'        => 'Active',
                    'reason'          => 'Standard onboarding',
                    'changed_by_name' => 'Rafiq Hossain',
                    'changed_by_id'   => (string) $manager->getKey(),
                    'timestamp'       => now()->subYear()->toIso8601String(),
                ],
                [
                    'from_state'      => 'Active',
                    'to_state'        => 'In Maintenance',
                    'reason'          => 'Transmission fluid leak and front brake disc replacement at Central Workshop',
                    'changed_by_name' => 'Rafiq Hossain',
                    'changed_by_id'   => (string) $manager->getKey(),
                    'timestamp'       => now()->subDays(3)->toIso8601String(),
                ]
            ],
            'fuel_type'           => 'Diesel',
            'odometer_km'         => 91200.0,
            'fuel_capacity_l'     => 120.0,
            'insurance_expiry'    => now()->addMonths(4),
            'registration_expiry' => now()->addMonths(7),
            'last_service_km'     => 80000.0,
            'next_service_km'     => 90000.0,
            'acquisition_date'    => now()->subYear(),
            'status_notes'        => 'Under repair at Central Workshop - expected completion in 2 days',
        ]);

        // Vehicle D: Retired Asset (Dispatch Blocked by Feature 1)
        $vehicle4 = Vehicle::create([
            'plate_number'        => 'DHA-CHA-09-4321',
            'engine_number'       => 'ENG-2014-NIS-0912',
            'chassis_number'      => 'CHS-2014-NS12-4401',
            'make'                => 'Nissan',
            'model'               => 'Caravan Van',
            'year'                => 2014,
            'vehicle_type'        => 'Van',
            'department'          => 'Operations',
            'lifecycle_state'     => Vehicle::LIFECYCLE_RETIRED,
            'lifecycle_history'   => [
                [
                    'from_state'      => 'Active',
                    'to_state'        => 'Retired',
                    'reason'          => 'Surpassed corporate 10-year asset lifecycle ceiling and high maintenance expense ratio',
                    'changed_by_name' => 'Rafiq Hossain',
                    'changed_by_id'   => (string) $manager->getKey(),
                    'timestamp'       => now()->subMonths(2)->toIso8601String(),
                ]
            ],
            'fuel_type'           => 'Diesel',
            'odometer_km'         => 285400.0,
            'fuel_capacity_l'     => 65.0,
            'insurance_expiry'    => now()->subMonths(1),
            'registration_expiry' => now()->subMonths(2),
            'status_notes'        => 'Decommissioned from active service',
        ]);

        // ===================================================================
        // 3. Feature 2: Drivers & Compliance Document Vault
        // ===================================================================

        // Driver 1: Fully Compliant Driver (Active, all docs valid)
        $driver1 = Driver::create([
            'user_id'                  => (string) $driverUser1->getKey(),
            'employee_id'              => 'EMP-DRV-001',
            'first_name'               => 'Mohammad',
            'last_name'                => 'Alam',
            'NID'                      => '19902692518000123',
            'contact_phone'            => '+8801711223344',
            'email'                    => 'driver1@fleetcare.app',
            'blood_group'              => 'B+',
            'emergency_contact_name'   => 'Rokeya Begum (Spouse)',
            'emergency_contact_phone'  => '+8801811223344',
            'license_number'           => 'LIC-DHA-2021-99823',
            'license_class'            => 'Heavy',
            'license_expiry'           => now()->addMonths(18),
            'medical_clearance_expiry' => now()->addMonths(9),
            'status'                   => Driver::STATUS_ACTIVE,
            'notes'                    => 'Senior heavy vehicle commercial driver with defensive driving badge.',
        ]);

        // Documents for Driver 1's Vault
        DriverDocument::create([
            'driver_id'       => (string) $driver1->getKey(),
            'document_type'   => DriverDocument::TYPE_DRIVING_LICENSE,
            'document_number' => 'LIC-DHA-2021-99823',
            'issue_date'      => now()->subYears(3),
            'expiry_date'     => now()->addMonths(18),
            'file_path'       => 'driver_vault/sample_license.pdf',
            'file_name'       => 'commercial_driving_license_heavy.pdf',
            'file_size'       => 1024 * 450,
            'mime_type'       => 'application/pdf',
            'status'          => DriverDocument::STATUS_VALID,
            'verified_by'     => 'Rafiq Hossain',
            'verified_at'     => now()->subMonths(2),
            'notes'           => 'BRTA verified heavy commercial license',
        ]);

        DriverDocument::create([
            'driver_id'       => (string) $driver1->getKey(),
            'document_type'   => DriverDocument::TYPE_MEDICAL_CLEARANCE,
            'document_number' => 'MED-CL-2024-082',
            'issue_date'      => now()->subMonths(3),
            'expiry_date'     => now()->addMonths(9),
            'file_path'       => 'driver_vault/medical_fit_cert.pdf',
            'file_name'       => 'annual_physical_and_vision_clearance.pdf',
            'file_size'       => 1024 * 320,
            'mime_type'       => 'application/pdf',
            'status'          => DriverDocument::STATUS_VALID,
            'verified_by'     => 'Rafiq Hossain',
            'verified_at'     => now()->subMonths(3),
            'notes'           => 'Clear vision and cardiovascular health test - certified fit',
        ]);

        DriverDocument::create([
            'driver_id'       => (string) $driver1->getKey(),
            'document_type'   => DriverDocument::TYPE_NID,
            'document_number' => '19902692518000123',
            'issue_date'      => now()->subYears(10),
            'expiry_date'     => null, // Lifetime
            'file_path'       => 'driver_vault/nid_smart_card.pdf',
            'file_name'       => 'smart_national_id_card.pdf',
            'file_size'       => 1024 * 210,
            'mime_type'       => 'application/pdf',
            'status'          => DriverDocument::STATUS_VALID,
            'verified_by'     => 'Rafiq Hossain',
            'verified_at'     => now()->subMonths(6),
        ]);

        // Driver 2: Expiring Soon Driver (License expires in 15 days)
        $driver2 = Driver::create([
            'employee_id'              => 'EMP-DRV-002',
            'first_name'               => 'Sumon',
            'last_name'                => 'Chandra',
            'NID'                      => '19942692518000456',
            'contact_phone'            => '+8801722334455',
            'email'                    => 'sumon@fleetcare.app',
            'blood_group'              => 'O+',
            'emergency_contact_name'   => 'Renu Das (Mother)',
            'emergency_contact_phone'  => '+8801922334455',
            'license_number'           => 'LIC-DHA-2019-11029',
            'license_class'            => 'Medium',
            'license_expiry'           => now()->addDays(15), // Expiring soon!
            'medical_clearance_expiry' => now()->addMonths(4),
            'status'                   => Driver::STATUS_ACTIVE,
            'notes'                    => 'Renewal notice dispatched to driver.',
        ]);

        DriverDocument::create([
            'driver_id'       => (string) $driver2->getKey(),
            'document_type'   => DriverDocument::TYPE_DRIVING_LICENSE,
            'document_number' => 'LIC-DHA-2019-11029',
            'issue_date'      => now()->subYears(5),
            'expiry_date'     => now()->addDays(15),
            'file_path'       => 'driver_vault/driver2_license.pdf',
            'file_name'       => 'driver_license_sumon.pdf',
            'file_size'       => 1024 * 380,
            'mime_type'       => 'application/pdf',
            'status'          => DriverDocument::STATUS_EXPIRING_SOON,
            'verified_by'     => 'Rafiq Hossain',
            'verified_at'     => now()->subMonths(1),
            'notes'           => 'Renewal slot scheduled at BRTA',
        ]);

        // Driver 3: Non-Compliant Driver (Expired License & Expired Medical - Dispatch Blocked)
        $driver3 = Driver::create([
            'employee_id'              => 'EMP-DRV-003',
            'first_name'               => 'Kamal',
            'last_name'                => 'Hasan',
            'NID'                      => '19872692518000789',
            'contact_phone'            => '+8801733445566',
            'email'                    => 'kamal@fleetcare.app',
            'blood_group'              => 'A+',
            'license_number'           => 'LIC-CTG-2018-44912',
            'license_class'            => 'Light',
            'license_expiry'           => now()->subDays(10), // EXPIRED
            'medical_clearance_expiry' => now()->subDays(2),  // EXPIRED
            'status'                   => Driver::STATUS_ACTIVE,
            'notes'                    => 'Suspended from duty until renewal certificates uploaded and verified.',
        ]);

        DriverDocument::create([
            'driver_id'       => (string) $driver3->getKey(),
            'document_type'   => DriverDocument::TYPE_DRIVING_LICENSE,
            'document_number' => 'LIC-CTG-2018-44912',
            'issue_date'      => now()->subYears(5),
            'expiry_date'     => now()->subDays(10),
            'file_path'       => 'driver_vault/kamal_license.pdf',
            'file_name'       => 'expired_license_kamal.pdf',
            'file_size'       => 1024 * 410,
            'mime_type'       => 'application/pdf',
            'status'          => DriverDocument::STATUS_EXPIRED,
            'verified_by'     => 'Rafiq Hossain',
            'verified_at'     => now()->subMonths(6),
        ]);

        // 4. Sample Trip (linking active vehicle and active driver)
        Trip::create([
            'vehicle_id'        => (string) $vehicle1->getKey(),
            'driver_id'         => (string) $driver1->getKey(),
            'status'            => Trip::STATUS_COMPLETED,
            'route_details'     => [
                'origin'      => 'Corporate Head Office, Dhaka',
                'destination' => 'Chittagong Export Processing Zone',
                'distance_km' => 262.5,
            ],
            'scheduled_time'    => now()->subDays(4)->setTime(8, 0),
            'actual_start_time' => now()->subDays(4)->setTime(8, 15),
            'actual_end_time'   => now()->subDays(3)->setTime(17, 30),
            'start_odometer_km' => 46000.0,
            'end_odometer_km'   => 48262.5,
            'cost_components'   => [
                'fuel_cost' => 1800.0,
                'toll_cost' => 150.0,
                'misc_cost' => 50.0,
                'total'     => 2000.0,
            ],
            'purpose'           => 'Corporate goods and customs documentation transit',
            'authorized_by'     => (string) $manager->getKey(),
        ]);

        // 5. Fuel Log
        FuelLog::create([
            'vehicle_id'        => (string) $vehicle1->getKey(),
            'driver_id'         => (string) $driver1->getKey(),
            'litres_filled'     => 45.0,
            'cost_per_litre'    => 115.0,
            'total_cost'        => 5175.0,
            'odometer_km'       => 44500.0,
            'fuel_station'      => 'Meghna Petroleum, Mirpur',
            'payment_method'    => 'Fleet Card',
            'filled_at'         => now()->subDays(8),
        ]);

        // 6. Audit Trail for Initial Registrations (Feature 20)
        AuditLog::record(
            action:   'system.database_seeded',
            entity:   'System',
            entityId: '0',
            before:   null,
            after:    ['seeded_vehicles' => 4, 'seeded_drivers' => 3, 'seeded_documents' => 5],
            actor:    $admin
        );
    }
}
