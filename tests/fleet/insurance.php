<?php
/**
 * Feature 15 — Insurance Policy & Expiry Notification Pipeline
 * Run from project root: php tests/fleet/insurance.php
 *
 * Creates a uniquely named temporary MongoDB database; never seeds the app database.
 */

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Driver;
use App\Models\InsurancePolicy;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\DispatchService;
use App\Services\InsuranceExpiryService;
use Illuminate\Support\Str;

$original     = config('database.connections.mongodb.database');
$testDatabase = 'fleetcare_verify_'.bin2hex(random_bytes(6));
$client       = \App\Support\MongoConnection::client(config('database.connections.mongodb.dsn'));

$hello = $client->selectDatabase('admin')->command(['hello' => 1])->toArray()[0];
if (empty($hello['setName'])) {
    throw new RuntimeException('Verification requires a replica set.');
}

config(['database.connections.mongodb.database' => $testDatabase]);
Illuminate\Support\Facades\DB::purge('mongodb');
$db = $client->selectDatabase($testDatabase);

$checks = 0;

function expect($condition, $label)
{
    global $checks;
    if (! $condition) {
        throw new RuntimeException('FAIL: '.$label);
    }
    $checks++;
    echo "PASS {$label}\n";
}

function invalid(callable $callback, $label)
{
    try {
        $callback();
    } catch (\Illuminate\Validation\ValidationException $e) {
        expect(true, $label);
        return;
    }
    throw new RuntimeException('FAIL: '.$label.' accepted');
}

try {
    // -------------------------------------------------------------------------
    // Setup: seed unique indexes
    // -------------------------------------------------------------------------
    $db->selectCollection('insurance_policies')->createIndex(
        ['policy_number' => 1],
        ['unique' => true, 'sparse' => true]
    );

    $actor = User::create([
        'name'      => 'Insurance Tester',
        'email'     => 'instest@example.test',
        'password'  => bcrypt(Str::random(32)),
        'role'      => 'fleet_manager',
        'is_active' => true,
    ]);

    $vehicle = Vehicle::create([
        'plate_number'    => 'INS-TEST-001',
        'lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE,
        'odometer_km'     => 5000,
        'last_service_km' => 0,
        'next_service_km' => 15000,
    ]);

    $vehicleId = (string) $vehicle->getKey();

    // -------------------------------------------------------------------------
    // 1. Policy creation — Insurance Policy type
    // -------------------------------------------------------------------------
    $policyA = InsurancePolicy::create([
        'vehicle_id'   => $vehicleId,
        'policy_type'  => InsurancePolicy::TYPE_INSURANCE,
        'policy_number' => 'POL-TEST-001',
        'provider'     => 'Test Insurance Co.',
        'issue_date'   => now()->subYear()->startOfDay(),
        'expiry_date'  => now()->addDays(20)->startOfDay(),
        'status'       => InsurancePolicy::STATUS_ACTIVE,
        'coverage_amount' => 500000,
        'premium_amount'  => 15000,
        'notified_windows' => [],
    ]);
    expect($policyA->exists, '1. Insurance Policy created');

    // -------------------------------------------------------------------------
    // 2. Policy creation — Fitness Certificate
    // -------------------------------------------------------------------------
    $policyB = InsurancePolicy::create([
        'vehicle_id'   => $vehicleId,
        'policy_type'  => InsurancePolicy::TYPE_FITNESS,
        'policy_number' => 'FIT-TEST-001',
        'provider'     => 'BRTA',
        'issue_date'   => now()->subYear()->startOfDay(),
        'expiry_date'  => now()->addDays(5)->startOfDay(),
        'status'       => InsurancePolicy::STATUS_ACTIVE,
        'notified_windows' => [],
    ]);
    expect($policyB->exists, '2. Fitness Certificate created');

    // -------------------------------------------------------------------------
    // 3. Policy creation — Tax Token
    // -------------------------------------------------------------------------
    $policyC = InsurancePolicy::create([
        'vehicle_id'   => $vehicleId,
        'policy_type'  => InsurancePolicy::TYPE_TAX_TOKEN,
        'policy_number' => 'TAX-TEST-001',
        'provider'     => 'City Corporation',
        'issue_date'   => now()->subYear()->startOfDay(),
        'expiry_date'  => now()->subDays(3)->startOfDay(),  // already expired
        'status'       => InsurancePolicy::STATUS_ACTIVE,
        'notified_windows' => [],
    ]);
    expect($policyC->exists, '3. Tax Token (expired) created');

    // -------------------------------------------------------------------------
    // 4. daysUntilExpiry() accuracy
    // -------------------------------------------------------------------------
    $daysA = $policyA->fresh()->daysUntilExpiry();
    expect($daysA >= 19 && $daysA <= 20, '4. daysUntilExpiry() ≈ 20 days for future policy');

    // -------------------------------------------------------------------------
    // 5. isExpiringSoon() and isExpired()
    // -------------------------------------------------------------------------
    expect($policyA->fresh()->isExpiringSoon(), '5a. policyA (20d) isExpiringSoon() within 30-day window');
    expect(! $policyA->fresh()->isExpired(), '5b. policyA (20d) is not expired');
    expect($policyC->fresh()->isExpired(), '5c. policyC (−3d) isExpired()');

    // -------------------------------------------------------------------------
    // 6. computed_status accessor
    // -------------------------------------------------------------------------
    expect($policyA->fresh()->computed_status === 'Expiring Soon', '6a. computed_status = Expiring Soon at 20 days');
    expect($policyC->fresh()->computed_status === 'Expired', '6b. computed_status = Expired for policyC');
    $policyFarFuture = InsurancePolicy::create([
        'vehicle_id'  => $vehicleId,
        'policy_type' => InsurancePolicy::TYPE_FITNESS,
        'expiry_date' => now()->addDays(90)->startOfDay(),
        'status'      => InsurancePolicy::STATUS_ACTIVE,
        'notified_windows' => [],
    ]);
    expect($policyFarFuture->fresh()->computed_status === 'Active', '6c. computed_status = Active at 90 days');
    $policyFarFuture->delete();

    // -------------------------------------------------------------------------
    // 7. resolveAlertWindow() threshold mapping
    // -------------------------------------------------------------------------
    $svc = app(InsuranceExpiryService::class);
    expect($svc->resolveAlertWindow(-1) === 'expired', '7a. resolveAlertWindow(-1) = expired');
    expect($svc->resolveAlertWindow(0)  === '1',       '7b. resolveAlertWindow(0)  = 1');
    expect($svc->resolveAlertWindow(1)  === '1',       '7c. resolveAlertWindow(1)  = 1');
    expect($svc->resolveAlertWindow(5)  === '7',       '7d. resolveAlertWindow(5)  = 7');
    expect($svc->resolveAlertWindow(7)  === '7',       '7e. resolveAlertWindow(7)  = 7');
    expect($svc->resolveAlertWindow(10) === '15',      '7f. resolveAlertWindow(10) = 15');
    expect($svc->resolveAlertWindow(15) === '15',      '7g. resolveAlertWindow(15) = 15');
    expect($svc->resolveAlertWindow(20) === '30',      '7h. resolveAlertWindow(20) = 30');
    expect($svc->resolveAlertWindow(30) === '30',      '7i. resolveAlertWindow(30) = 30');
    expect($svc->resolveAlertWindow(31) === null,      '7j. resolveAlertWindow(31) = null (outside window)');

    // -------------------------------------------------------------------------
    // 8. scanAndNotify() — first run sends alerts, updates notified_windows
    // -------------------------------------------------------------------------
    $result1 = $svc->scanAndNotify(false, $actor);
    expect($result1['scanned'] >= 3, '8a. scanAndNotify scanned >= 3 policies');
    expect($result1['alerts_sent'] >= 2, '8b. scanAndNotify sent >= 2 alerts (20d + 5d + −3d windows)');
    $policyARefresh = $policyA->fresh();
    expect(in_array('30', array_map('strval', $policyARefresh->notified_windows ?? []), true),
        '8c. policyA has notified_windows=[30]');

    // -------------------------------------------------------------------------
    // 9. scanAndNotify() deduplication — second run skips already-notified windows
    // -------------------------------------------------------------------------
    $result2 = $svc->scanAndNotify(false, $actor);
    expect($result2['skipped_duplicate'] >= 2, '9. Second scanAndNotify skips duplicates');
    expect($result2['alerts_sent'] === 0, '9b. No new alerts sent on second run');

    // -------------------------------------------------------------------------
    // 10. scanAndNotify() — expired window marks policy status = Expired
    // -------------------------------------------------------------------------
    $policyCFresh = $policyC->fresh();
    expect(
        $policyCFresh !== null && $policyCFresh->status === InsurancePolicy::STATUS_EXPIRED,
        '10. policyC status set to Expired by scanAndNotify'
    );

    // -------------------------------------------------------------------------
    // 11. getBlockingExpiredInsurancePolicy() — returns null when active policy exists
    // -------------------------------------------------------------------------
    $blocking = $svc->getBlockingExpiredInsurancePolicy($vehicleId);
    // policyA is still Active and not expired (20 days out) → no block
    expect($blocking === null, '11. getBlockingExpiredInsurancePolicy returns null when valid active policy exists');

    // -------------------------------------------------------------------------
    // 12. getBlockingExpiredInsurancePolicy() — returns expired policy when no valid active exists
    // -------------------------------------------------------------------------
    $vehicleB = Vehicle::create([
        'plate_number'    => 'INS-TEST-002',
        'lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE,
        'odometer_km'     => 1000,
        'last_service_km' => 0,
        'next_service_km' => 10000,
    ]);
    $vehicleBId = (string) $vehicleB->getKey();

    $expiredPolicy = InsurancePolicy::create([
        'vehicle_id'  => $vehicleBId,
        'policy_type' => InsurancePolicy::TYPE_INSURANCE,
        'expiry_date' => now()->subDays(10)->startOfDay(),
        'status'      => InsurancePolicy::STATUS_EXPIRED,
        'notified_windows' => ['expired'],
    ]);
    $blockingB = $svc->getBlockingExpiredInsurancePolicy($vehicleBId);
    expect($blockingB !== null && (string) $blockingB->getKey() === (string) $expiredPolicy->getKey(),
        '12. getBlockingExpiredInsurancePolicy returns expired policy when no valid active exists');

    // -------------------------------------------------------------------------
    // 13. DispatchService::canDispatch() — BLOCKS when InsurancePolicy expired
    // -------------------------------------------------------------------------
    $driver = Driver::create([
        'first_name'               => 'Test',
        'last_name'                => 'Driver',
        'license_number'           => 'DL-INS-001',
        'license_class'            => 'Medium',
        'license_expiry'           => now()->addYear(),
        'medical_clearance_expiry' => now()->addYear(),
        'status'                   => Driver::STATUS_ACTIVE,
    ]);
    $driverId = (string) $driver->getKey();

    $vehicleB->insurance_expiry = now()->addYear(); // override legacy field so only InsurancePolicy check triggers
    $vehicleB->save();
    $dispatchSvc = app(DispatchService::class);
    $allowedB = $dispatchSvc->canDispatch($vehicleBId, $driverId);
    $errorsB  = implode(' ', $dispatchSvc->getErrors());
    expect(! $allowedB && str_contains(strtolower($errorsB), 'insurance'),
        '13. DispatchService blocks dispatch when InsurancePolicy is expired');

    // -------------------------------------------------------------------------
    // 14. DispatchService::canDispatch() — ALLOWS when active non-expired policy exists
    // -------------------------------------------------------------------------
    // policyA is Active and not expired; legacy insurance_expiry need not block either
    $vehicle->insurance_expiry = now()->addDays(25);
    $vehicle->save();
    $allowedA = $dispatchSvc->canDispatch($vehicleId, $driverId);
    expect($allowedA === true, '14. DispatchService allows dispatch when active non-expired InsurancePolicy exists');

    // -------------------------------------------------------------------------
    // 15. syncVehicleInsuranceExpiry() updates vehicle.insurance_expiry
    // -------------------------------------------------------------------------
    $svc->syncVehicleInsuranceExpiry($vehicle->fresh());
    $vehicleFresh = $vehicle->fresh();
    expect($vehicleFresh->insurance_expiry !== null, '15. syncVehicleInsuranceExpiry sets vehicle.insurance_expiry');

    // -------------------------------------------------------------------------
    // 16. Renew workflow: new policy with renewed_from_id, old marked Renewed
    // -------------------------------------------------------------------------
    $renewedPolicy = InsurancePolicy::create([
        'vehicle_id'      => $vehicleId,
        'policy_type'     => InsurancePolicy::TYPE_INSURANCE,
        'policy_number'   => 'POL-TEST-002',
        'provider'        => 'Test Insurance Co.',
        'issue_date'      => now()->startOfDay(),
        'expiry_date'     => now()->addYear()->startOfDay(),
        'status'          => InsurancePolicy::STATUS_ACTIVE,
        'renewed_from_id' => (string) $policyA->getKey(),
        'notified_windows' => [],
    ]);
    $policyA->status = InsurancePolicy::STATUS_RENEWED;
    $policyA->save();
    expect($renewedPolicy->renewed_from_id === (string) $policyA->getKey(), '16a. renewed policy has correct renewed_from_id');
    expect($policyA->fresh()->status === InsurancePolicy::STATUS_RENEWED, '16b. original policy status = Renewed');
    expect($renewedPolicy->fresh()->status === InsurancePolicy::STATUS_ACTIVE, '16c. new policy status = Active');

    // -------------------------------------------------------------------------
    // 17. getBlockingExpiredInsurancePolicy() after renewal — no longer blocked
    // -------------------------------------------------------------------------
    $blockingAfterRenew = $svc->getBlockingExpiredInsurancePolicy($vehicleId);
    expect($blockingAfterRenew === null, '17. No block after valid renewal for vehicleId');

    echo "\n✓ All {$checks} insurance checks passed.\n";

} finally {
    // -------------------------------------------------------------------------
    // Teardown — same pattern as integration.php
    // -------------------------------------------------------------------------
    if (str_starts_with($testDatabase, 'fleetcare_verify_') && $testDatabase !== $original) {
        try {
            $client->dropDatabase($testDatabase);
        } catch (\MongoDB\Driver\Exception\CommandException $e) {
            $cleaned = 0;
            try {
                foreach ($db->listCollections() as $collectionInfo) {
                    $colName = $collectionInfo->getName();
                    try {
                        $db->dropCollection($colName);
                        $cleaned++;
                    } catch (\Throwable) {
                        $db->selectCollection($colName)->deleteMany([]);
                        $cleaned++;
                    }
                }
            } catch (\Throwable) {
                // ignore listing restrictions
            }
            fwrite(STDERR, "NOTE: dropDatabase denied on {$testDatabase} ({$e->getMessage()}); cleaned {$cleaned} temporary collection(s) instead.\n");
        }
    }
    config(['database.connections.mongodb.database' => $original]);
    \Illuminate\Support\Facades\DB::purge('mongodb');
}
