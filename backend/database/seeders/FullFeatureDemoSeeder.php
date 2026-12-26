<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\ClientBooking;
use App\Models\Driver;
use App\Models\DriverShift;
use App\Models\FuelLog;
use App\Models\Incident;
use App\Models\InsurancePolicy;
use App\Models\SparePart;
use App\Models\Tire;
use App\Models\TollExpense;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\DriverScoreService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Non-destructive, idempotent demo data seeder for testing every FleetCare feature.
 * Safe to run multiple times — NEVER truncates or deletes existing records.
 */
class FullFeatureDemoSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Reuse existing non-destructive team seeders
        $this->call(ClientBookingDemoSeeder::class);
        $this->call(ProjuktiDemoSeeder::class);

        $manager = User::where('role', User::ROLE_FLEET_MANAGER)->first()
            ?? User::where('role', User::ROLE_SUPER_ADMIN)->first();
        $activeVehicle = Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_ACTIVE)->orderBy('plate_number')->first();
        $otherVehicle = Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_ACTIVE)->orderByDesc('plate_number')->first();
        $driver = Driver::where('status', 'Active')->orderBy('employee_id')->first();
        $trip = Trip::orderByDesc('scheduled_time')->first();
        $vendor = Vendor::where('is_active', true)->first();

        if (! $activeVehicle || ! $driver || ! $manager) {
            $this->command?->warn('Base vehicle, driver, or manager missing — seed base records first.');
            return;
        }

        // Extra finance demo user for RBAC testing (safe firstOrCreate)
        User::firstOrCreate(['email' => 'finance.demo@fleetcare.app'], [
            'name'       => 'Nadia Karim',
            'password'   => Hash::make('DemoFinance!2026'),
            'role'       => User::ROLE_FINANCE,
            'department' => 'Finance & Audit',
            'is_active'  => true,
        ]);

        // 2. Feature 15 — Insurance Policies (active + expiring soon windows)
        InsurancePolicy::firstOrCreate(
            ['policy_number' => 'DEMO-INS-2026-001'],
            [
                'vehicle_id'      => (string) $activeVehicle->getKey(),
                'policy_type'     => InsurancePolicy::TYPE_INSURANCE,
                'provider'        => 'Green Delta Insurance',
                'issue_date'      => now()->subMonths(6)->format('Y-m-d'),
                'expiry_date'     => now()->addDays(180)->format('Y-m-d'),
                'coverage_amount' => 1500000,
                'premium_amount'  => 24500,
                'status'          => InsurancePolicy::STATUS_ACTIVE,
                'notes'           => 'Comprehensive fleet insurance policy (demo).',
                'notified_windows' => [],
            ]
        );

        InsurancePolicy::firstOrCreate(
            ['policy_number' => 'DEMO-FIT-2026-002'],
            [
                'vehicle_id'      => (string) ($otherVehicle?->getKey() ?? $activeVehicle->getKey()),
                'policy_type'     => InsurancePolicy::TYPE_FITNESS,
                'provider'        => 'BRTA Dhaka Metro',
                'issue_date'      => now()->subMonths(11)->format('Y-m-d'),
                'expiry_date'     => now()->addDays(12)->format('Y-m-d'),
                'coverage_amount' => 0,
                'premium_amount'  => 4800,
                'status'          => InsurancePolicy::STATUS_ACTIVE,
                'notes'           => 'Expiring within 15-day alert window (demo).',
                'notified_windows' => [],
            ]
        );

        InsurancePolicy::firstOrCreate(
            ['policy_number' => 'DEMO-TAX-2026-003'],
            [
                'vehicle_id'      => (string) $activeVehicle->getKey(),
                'policy_type'     => InsurancePolicy::TYPE_TAX_TOKEN,
                'provider'        => 'BRTA Revenue',
                'issue_date'      => now()->subMonths(12)->format('Y-m-d'),
                'expiry_date'     => now()->addDays(26)->format('Y-m-d'),
                'coverage_amount' => 0,
                'premium_amount'  => 7500,
                'status'          => InsurancePolicy::STATUS_ACTIVE,
                'notes'           => 'Upcoming 30-day renewal reminder (demo).',
                'notified_windows' => [],
            ]
        );

        // 3. Feature 18 — Driver Shifts
        $shiftStart = now()->addDay()->setTime(8, 0)->startOfMinute();
        DriverShift::firstOrCreate(
            [
                'driver_id' => (string) $driver->getKey(),
                'starts_at' => $shiftStart,
            ],
            [
                'type'       => DriverShift::DUTY,
                'ends_at'    => $shiftStart->copy()->addHours(8),
                'status'     => 'scheduled',
                'notes'      => 'Demo morning shuttle & airport pickup shift.',
                'created_by' => (string) $manager->getKey(),
            ]
        );

        // 4. Feature 7 — Fuel Logs (including Nov & Dec 2026 so Monthly CPK chart plots cleanly)
        $novDate = Carbon::parse('2026-11-12 10:00:00');
        if (! FuelLog::where('receipt_number', 'DEMO-FUEL-NOV-01')->exists()) {
            FuelLog::create([
                'vehicle_id'     => (string) $activeVehicle->getKey(),
                'driver_id'      => (string) $driver->getKey(),
                'logged_by'      => (string) $manager->getKey(),
                'receipt_number' => 'DEMO-FUEL-NOV-01',
                'station'        => 'Padma Filling Station, Tejgaon',
                'fuel_type'      => $activeVehicle->fuel_type ?? 'Diesel',
                'litres'         => 45.0,
                'liters'         => 45.0,
                'price_per_litre'=> 109.0,
                'cost'           => 4905.0,
                'total_cost'     => 4905.0,
                'odometer_km'    => 48262.5,
                'distance_delta' => 450.0,
                'efficiency_km_l'=> 10.0,
                'is_anomaly'     => false,
                'logged_at'      => $novDate,
                'filled_at'      => $novDate,
                'notes'          => 'Demo November highway refuel.',
            ]);
        }

        $decDate = now()->subDays(3)->setTime(14, 30);
        if (! FuelLog::where('receipt_number', 'DEMO-FUEL-DEC-02')->exists()) {
            FuelLog::create([
                'vehicle_id'     => (string) $activeVehicle->getKey(),
                'driver_id'      => (string) $driver->getKey(),
                'logged_by'      => (string) $manager->getKey(),
                'receipt_number' => 'DEMO-FUEL-DEC-02',
                'station'        => 'Jamuna Oil Depot, Uttara',
                'fuel_type'      => $activeVehicle->fuel_type ?? 'Diesel',
                'litres'         => 60.0,
                'liters'         => 60.0,
                'price_per_litre'=> 109.0,
                'cost'           => 6540.0,
                'total_cost'     => 6540.0,
                'odometer_km'    => 48562.5,
                'distance_delta' => 300.0,
                'efficiency_km_l'=> 5.0,
                'is_anomaly'     => true,
                'anomaly_reason' => 'Efficiency dropped sharply below moving average (demo anomaly).',
                'logged_at'      => $decDate,
                'filled_at'      => $decDate,
                'notes'          => 'Demo fuel anomaly flagged entry.',
            ]);
        }

        // 5. Feature 8 — Toll & Parking Expenses
        if (! TollExpense::where('reference_number', 'DEMO-TOLL-001')->exists()) {
            TollExpense::create([
                'vehicle_id'       => (string) $activeVehicle->getKey(),
                'trip_id'          => $trip ? (string) $trip->getKey() : null,
                'driver_id'        => (string) $driver->getKey(),
                'logged_by'        => (string) $manager->getKey(),
                'reference_number' => 'DEMO-TOLL-001',
                'expense_type'     => 'toll',
                'amount'           => 450.0,
                'location'         => 'Dhaka Elevated Expressway',
                'logged_at'        => Carbon::parse('2026-11-03 09:15:00'),
                'notes'            => 'Demo expressway toll charge.',
            ]);
        }

        if (! TollExpense::where('reference_number', 'DEMO-PARK-002')->exists()) {
            TollExpense::create([
                'vehicle_id'       => (string) $activeVehicle->getKey(),
                'trip_id'          => $trip ? (string) $trip->getKey() : null,
                'driver_id'        => (string) $driver->getKey(),
                'logged_by'        => (string) $manager->getKey(),
                'reference_number' => 'DEMO-PARK-002',
                'expense_type'     => 'parking',
                'amount'           => 200.0,
                'location'         => 'Hazrat Shahjalal Airport Parking',
                'logged_at'        => now()->subDays(2)->setTime(11, 0),
                'notes'            => 'Demo airport terminal parking fee.',
            ]);
        }

        // 6. Feature 10 — Work Order (Pending Approval)
        if ($vendor && ! WorkOrder::where('title', 'DEMO 10,000km Oil & Filter Service')->exists()) {
            WorkOrder::create([
                'vehicle_id'      => (string) $activeVehicle->getKey(),
                'vendor_id'       => (string) $vendor->getKey(),
                'requested_by'    => (string) $manager->getKey(),
                'title'           => 'DEMO 10,000km Oil & Filter Service',
                'type'            => 'Preventive',
                'priority'        => 'Medium',
                'status'          => 'Pending Approval',
                'estimated_cost'  => 6500.0,
                'description'     => 'Routine oil change, oil filter swap, and brake pad check (demo).',
                'scheduled_date'  => now()->addDays(4)->format('Y-m-d'),
            ]);
        }

        // 7. Feature 13 — Open Incident Report
        if (! Incident::where('reference_code', 'INC-DEMO-0001')->exists()) {
            Incident::create([
                'reference_code' => 'INC-DEMO-0001',
                'vehicle_id'     => (string) $activeVehicle->getKey(),
                'driver_id'      => (string) $driver->getKey(),
                'trip_id'        => $trip ? (string) $trip->getKey() : null,
                'reported_by'    => (string) $manager->getKey(),
                'category'       => 'near_miss',
                'severity'       => 'minor',
                'status'         => Incident::STATUS_OPEN,
                'occurred_at'    => now()->subDays(1)->setTime(16, 15),
                'location'       => 'Banani Flyover, Dhaka',
                'description'    => 'Demo near-miss incident logged for testing review and closure workflow.',
                'photos'         => [],
                'status_history' => [
                    [
                        'from'    => null,
                        'to'      => Incident::STATUS_OPEN,
                        'by'      => (string) $manager->getKey(),
                        'by_name' => $manager->name,
                        'note'    => 'Initial demo incident logged.',
                        'at'      => now()->subDays(1)->toIso8601String(),
                    ],
                ],
            ]);
        }

        // 8. Feature 16 — Recalculate current month Driver Scores
        try {
            app(DriverScoreService::class)->recalculateForPeriod(now()->format('Y-m'));
        } catch (\Throwable $e) {
            // Non-fatal during seed
        }

        // 9. Feature 20 — One idempotent Audit Log record marking demo seed
        if (! AuditLog::where('action', 'system.demo_data_seeded')->exists()) {
            AuditLog::record(
                action:   'system.demo_data_seeded',
                entity:   'System',
                entityId: 'full-demo-seed',
                before:   null,
                after:    ['seeded_by' => 'FullFeatureDemoSeeder', 'timestamp' => now()->toIso8601String()],
            );
        }

        $this->command?->info('FullFeatureDemoSeeder completed safely (non-destructive).');
    }
}
