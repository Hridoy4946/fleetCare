<?php
/**
 * Feature 20 — System Audit Trail & Administrative Activity Logging
 * Run from project root: php tests/fleet/audit.php
 *
 * Uses a temporary MongoDB database; never touches the app database.
 */

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\AuditLogController;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

$original     = config('database.connections.mongodb.database');
$testDatabase = 'fleetcare_verify_' . bin2hex(random_bytes(6));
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
        throw new RuntimeException('FAIL: ' . $label);
    }
    $checks++;
    echo "PASS {$label}\n";
}

function expectForbidden(callable $callback, $label)
{
    try {
        $callback();
    } catch (HttpException $e) {
        if ($e->getStatusCode() === 403) {
            expect(true, $label);
            return;
        }
        throw new RuntimeException("FAIL: {$label} threw HTTP {$e->getStatusCode()} instead of 403");
    }
    throw new RuntimeException("FAIL: {$label} was allowed instead of returning 403");
}

try {
    /** @var AuditLogger $logger */
    $logger     = app(AuditLogger::class);
    /** @var AuditLogController $controller */
    $controller = app(AuditLogController::class);

    $admin = User::create([
        'name'      => 'Audit Admin',
        'email'     => 'auditadmin@example.test',
        'password'  => bcrypt(Str::random(32)),
        'role'      => User::ROLE_SUPER_ADMIN,
        'is_active' => true,
    ]);

    $manager = User::create([
        'name'      => 'Fleet Manager',
        'email'     => 'auditmgr@example.test',
        'password'  => bcrypt(Str::random(32)),
        'role'      => User::ROLE_FLEET_MANAGER,
        'is_active' => true,
    ]);

    $driverUser = User::create([
        'name'      => 'Driver User',
        'email'     => 'auditdriver@example.test',
        'password'  => bcrypt(Str::random(32)),
        'role'      => User::ROLE_DRIVER,
        'is_active' => true,
    ]);

    $clientUser = User::create([
        'name'      => 'Client User',
        'email'     => 'auditclient@example.test',
        'password'  => bcrypt(Str::random(32)),
        'role'      => User::ROLE_CLIENT,
        'is_active' => true,
    ]);

    $financeUser = User::create([
        'name'      => 'Finance User',
        'email'     => 'auditfinance@example.test',
        'password'  => bcrypt(Str::random(32)),
        'role'      => User::ROLE_FINANCE,
        'is_active' => true,
    ]);

    $vehicle = Vehicle::create([
        'plate_number'    => 'AUD-TEST-001',
        'lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE,
        'odometer_km'     => 1000,
    ]);

    // -------------------------------------------------------------------------
    // 1. AuditLogger::log() records actor, timestamp, entity, summary, before/after
    // -------------------------------------------------------------------------
    $log1 = $logger->log(
        action:   'vehicle.schedule_updated',
        entity:   'Vehicle',
        entityId: (string) $vehicle->getKey(),
        before:   ['next_service_km' => 10000, 'next_service_at' => '2026-10-01'],
        after:    ['next_service_km' => 15000, 'next_service_at' => '2026-12-01'],
        actor:    $manager
    );

    expect($log1->exists, '1a. AuditLog entry persisted');
    expect($log1->actor_id === (string) $manager->getKey(), '1b. actor_id recorded');
    expect($log1->actor_name === 'Fleet Manager', '1c. actor_name snapshot recorded');
    expect($log1->actor_role === User::ROLE_FLEET_MANAGER, '1d. actor_role snapshot recorded');
    expect($log1->timestamp !== null, '1e. timestamp recorded');
    expect(($log1->before['next_service_km'] ?? null) === 10000, '1f. before state accessible');
    expect(($log1->after['next_service_km'] ?? null) === 15000, '1g. after state accessible');
    expect(str_contains((string) $log1->summary, 'vehicle.schedule_updated'), '1h. summary generated');

    // -------------------------------------------------------------------------
    // 2. Sensitive action helpers: dispatch_blocked, role_changed, trip.cancelled
    // -------------------------------------------------------------------------
    $logBlocked = $logger->logDispatchBlocked(
        vehicleId: (string) $vehicle->getKey(),
        driverId:  'drv-001',
        errors:    ['Vehicle insurance expired'],
        actor:     $manager
    );
    expect($logBlocked->action === 'trip.dispatch_blocked', '2a. logDispatchBlocked records trip.dispatch_blocked');
    expect(in_array('Vehicle insurance expired', $logBlocked->after['reasons'] ?? [], true), '2b. block reason stored');

    $logRole = $logger->logRoleChange($driverUser, User::ROLE_DRIVER, User::ROLE_MAINTENANCE_STAFF, $admin);
    expect($logRole->action === 'user.role_changed', '2c. logRoleChange records user.role_changed');
    expect(($logRole->before['role'] ?? null) === User::ROLE_DRIVER, '2d. before role captured');
    expect(($logRole->after['role'] ?? null) === User::ROLE_MAINTENANCE_STAFF, '2e. after role captured');

    $logCancel = AuditLog::record(
        action:   'trip.cancelled',
        entity:   'Trip',
        entityId: 'trip-xyz-999',
        before:   ['status' => 'Scheduled'],
        after:    ['status' => 'Cancelled', 'reason' => 'Client rescheduled'],
        actor:    $manager
    );
    expect($logCancel->action === 'trip.cancelled', '2f. Backward-compatible AuditLog::record() works');

    // -------------------------------------------------------------------------
    // 3. computeDiff() produces structured before/after rows
    // -------------------------------------------------------------------------
    $diff = $logger->computeDiff($log1->before, $log1->after);
    expect(count($diff) === 2, '3a. computeDiff returns 2 field rows');
    expect($diff[0]['field'] === 'next_service_km' && $diff[0]['changed'] === true, '3b. changed flag true for modified field');

    // -------------------------------------------------------------------------
    // 4. Role authorization checks (RBAC)
    // -------------------------------------------------------------------------
    expect($logger->canView($admin) === true,   '4a. super_admin authorized');
    expect($logger->canView($manager) === true, '4b. fleet_manager authorized');
    expect($logger->canView($driverUser) === false,  '4c. driver denied');
    expect($logger->canView($clientUser) === false,  '4d. client denied');
    expect($logger->canView($financeUser) === false, '4e. finance denied');
    expect($logger->canView(null) === false,         '4f. unauthenticated denied');

    Auth::login($driverUser);
    expectForbidden(fn () => $controller->index(Request::create('/audit-logs', 'GET')), '4g. driver HTTP index returns 403');
    expectForbidden(fn () => $controller->show($log1), '4h. driver HTTP show returns 403');
    expectForbidden(fn () => $controller->export(Request::create('/audit-logs/export', 'GET')), '4i. driver HTTP export returns 403');

    Auth::login($clientUser);
    expectForbidden(fn () => $controller->index(Request::create('/audit-logs', 'GET')), '4j. client HTTP index returns 403');

    // -------------------------------------------------------------------------
    // 5. Filtering, index & show Blade rendering as super_admin
    // -------------------------------------------------------------------------
    Auth::login($admin);
    \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag());

    $indexView = $controller->index(Request::create('/audit-logs', 'GET', [
        'entity' => 'User',
        'action' => 'user.role',
        'from'   => now()->format('Y-m-d'),
        'to'     => now()->format('Y-m-d'),
    ]));
    $indexData = $indexView->getData();
    expect($indexData['logs']->total() === 1, '5a. filtered index returns 1 matching User role change log');
    $indexHtml = $indexView->render();
    expect(str_contains($indexHtml, 'user.role_changed'), '5b. audit_logs.index renders action badge');
    expect(str_contains($indexHtml, 'Export CSV'), '5c. audit_logs.index renders Export CSV link');

    $showView = $controller->show($log1);
    $showHtml = $showView->render();
    expect(str_contains($showHtml, 'next_service_km'), '5d. audit_logs.show renders diff field');
    expect(str_contains($showHtml, '15000'), '5e. audit_logs.show renders after value');

    // -------------------------------------------------------------------------
    // 6. Compliance Export (CSV and JSON) honoring active filters
    // -------------------------------------------------------------------------
    $csvResp = $controller->export(Request::create('/audit-logs/export', 'GET', [
        'format' => 'csv',
        'entity' => 'Trip',
    ]));
    expect($csvResp->getStatusCode() === 200, '6a. CSV export returns 200');
    expect(str_contains((string) $csvResp->headers->get('Content-Type'), 'text/csv'), '6b. CSV Content-Type header set');
    $csvBody = (string) $csvResp->getContent();
    expect(str_contains($csvBody, 'trip.cancelled') && ! str_contains($csvBody, 'user.role_changed'), '6c. CSV export honors entity filter');

    $jsonResp = $controller->export(Request::create('/audit-logs/export', 'GET', [
        'format' => 'json',
        'q'      => 'dispatch_blocked',
    ]));
    expect($jsonResp->getStatusCode() === 200, '6d. JSON export returns 200');
    $decoded = json_decode((string) $jsonResp->getContent(), true);
    expect(is_array($decoded) && count($decoded) === 1 && $decoded[0]['action'] === 'trip.dispatch_blocked', '6e. JSON export honors keyword filter');

    // -------------------------------------------------------------------------
    // 7. Immutability: no edit/delete routes registered for audit-logs
    // -------------------------------------------------------------------------
    $routes = app('router')->getRoutes();
    expect($routes->getByName('audit-logs.destroy') === null, '7a. No audit-logs.destroy route');
    expect($routes->getByName('audit-logs.update') === null,  '7b. No audit-logs.update route');

    echo "\n✓ All {$checks} audit trail checks passed.\n";

} finally {
    Auth::logout();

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
            } catch (\Throwable) {}
            fwrite(STDERR, "NOTE: dropDatabase denied on {$testDatabase} ({$e->getMessage()}); cleaned {$cleaned} collection(s).\n");
        }
    }
    config(['database.connections.mongodb.database' => $original]);
    \Illuminate\Support\Facades\DB::purge('mongodb');
}
