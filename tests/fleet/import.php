<?php
/**
 * Feature 19 — Bulk Asset & Fleet Data Import Processor with Validation
 * Run from project root: php tests/fleet/import.php
 *
 * Uses a temporary MongoDB database; never touches the app database.
 * Writes temporary CSV files to sys_get_temp_dir().
 */

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\BulkFleetImportService;
use Illuminate\Support\Str;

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

$checks  = 0;
$tmpFiles = [];

function expect($condition, $label)
{
    global $checks;
    if (! $condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    $checks++;
    echo "PASS {$label}\n";
}

function writeTmpCsv(string $content): string
{
    global $tmpFiles;
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'import_test_' . bin2hex(random_bytes(4)) . '.csv';
    file_put_contents($path, $content);
    $tmpFiles[] = $path;
    return $path;
}

/** @var BulkFleetImportService $svc */
$svc = app(BulkFleetImportService::class);

try {
    // -------------------------------------------------------------------------
    // 1. Sample CSV templates are non-empty and contain expected headers
    // -------------------------------------------------------------------------
    $vehicleCsv = $svc->sampleCsv('vehicle');
    $driverCsv  = $svc->sampleCsv('driver');
    expect(str_contains($vehicleCsv, 'plate_number'),  '1a. Vehicle sample CSV contains plate_number column');
    expect(str_contains($vehicleCsv, 'engine_number'), '1b. Vehicle sample CSV contains engine_number column');
    expect(str_contains($driverCsv, 'employee_id'),    '1c. Driver sample CSV contains employee_id column');
    expect(str_contains($driverCsv, 'NID'),            '1d. Driver sample CSV contains NID column');

    // -------------------------------------------------------------------------
    // 2. Valid vehicle rows — imported correctly
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km,fuel_capacity_l,acquisition_date,insurance_expiry,registration_expiry,next_service_km,notes
IMP-001,ENG-IMP-001,CHS-IMP-001,Toyota,Hiace,2022,Van,Logistics & Transport,Active,Diesel,45000,70,2022-01-15,2026-06-30,2026-12-31,55000,Test van
IMP-002,ENG-IMP-002,CHS-IMP-002,Mitsubishi,L200,2021,Pickup,Field Support,Active,Diesel,62000,60,2021-03-10,2025-11-30,2026-06-30,70000,
CSV);

    $result = $svc->import($csv, 'vehicle');
    expect($result['total_rows'] === 2,     '2a. Vehicle import: 2 total rows');
    expect($result['imported_count'] === 2, '2b. Vehicle import: 2 rows imported');
    expect($result['failed_count'] === 0,   '2c. Vehicle import: 0 failures');
    expect(Vehicle::where('plate_number', 'IMP-001')->exists(), '2d. IMP-001 persisted in DB');
    expect(Vehicle::where('plate_number', 'IMP-002')->exists(), '2e. IMP-002 persisted in DB');

    // -------------------------------------------------------------------------
    // 3. Invalid vehicle rows — missing required fields, bad enum, bad year
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km
,ENG-BAD-001,CHS-BAD-001,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
IMP-BAD-002,,CHS-BAD-002,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
IMP-BAD-003,ENG-BAD-003,,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
IMP-BAD-004,ENG-BAD-004,CHS-BAD-004,,,2022,Van,Operations,Active,Diesel,10000
IMP-BAD-005,ENG-BAD-005,CHS-BAD-005,Toyota,Hiace,1979,Van,Operations,Active,Diesel,10000
IMP-BAD-006,ENG-BAD-006,CHS-BAD-006,Toyota,Hiace,2022,Spaceship,Operations,Active,Diesel,10000
IMP-BAD-007,ENG-BAD-007,CHS-BAD-007,Toyota,Hiace,2022,Van,Operations,Active,Kerosene,10000
IMP-BAD-008,ENG-BAD-008,CHS-BAD-008,Toyota,Hiace,2022,Van,Operations,Active,Diesel,-5
CSV);

    $result = $svc->import($csv, 'vehicle');
    expect($result['total_rows'] === 8,     '3a. Invalid vehicle batch: 8 total rows');
    expect($result['imported_count'] === 0, '3b. Invalid vehicle batch: 0 imported');
    expect($result['failed_count'] === 8,   '3c. Invalid vehicle batch: 8 failures');

    // Check specific error messages
    $errors = collect($result['errors'])->keyBy('row');
    expect(isset($errors[2]) && collect($errors[2]['reasons'])->contains(fn($r) => str_contains($r, 'plate_number')),
        '3d. Row 2: missing plate_number error reported');
    expect(isset($errors[6]) && collect($errors[6]['reasons'])->contains(fn($r) => str_contains($r, '1979')),
        '3e. Row 6: invalid year 1979 reported');
    expect(isset($errors[7]) && collect($errors[7]['reasons'])->contains(fn($r) => str_contains($r, 'vehicle_type')),
        '3f. Row 7: invalid vehicle_type Spaceship reported');
    expect(isset($errors[8]) && collect($errors[8]['reasons'])->contains(fn($r) => str_contains($r, 'fuel_type')),
        '3g. Row 8: invalid fuel_type Kerosene reported');
    expect(isset($errors[9]) && collect($errors[9]['reasons'])->contains(fn($r) => str_contains($r, 'odometer_km')),
        '3h. Row 9: negative odometer_km reported');

    // -------------------------------------------------------------------------
    // 4. Duplicate plates within same file — second occurrence rejected, first imported
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km
DUP-PLATE-01,ENG-DUP-01,CHS-DUP-01,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
DUP-PLATE-01,ENG-DUP-02,CHS-DUP-02,Toyota,Hiace,2022,Van,Operations,Active,Diesel,20000
CSV);

    $result = $svc->import($csv, 'vehicle');
    expect($result['total_rows'] === 2,     '4a. Within-file duplicate: 2 total rows');
    expect($result['imported_count'] === 1, '4b. Within-file duplicate: 1 row imported (first)');
    expect($result['failed_count'] === 1,   '4c. Within-file duplicate: 1 row rejected (duplicate)');
    expect(
        str_contains($result['errors'][0]['reasons'][0] ?? '', 'Duplicate') ||
        str_contains($result['errors'][0]['reasons'][0] ?? '', 'plate_number'),
        '4d. Rejection reason mentions duplicate plate_number'
    );

    // -------------------------------------------------------------------------
    // 5. Duplicate plate against existing DB record — rejected
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km
IMP-001,ENG-NEW-99,CHS-NEW-99,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
CSV);

    $result = $svc->import($csv, 'vehicle');
    expect($result['imported_count'] === 0, '5a. DB-duplicate plate rejected: 0 imported');
    expect(
        collect($result['errors'][0]['reasons'] ?? [])->contains(fn($r) => str_contains($r, 'already exists')),
        '5b. Error message mentions already exists in database'
    );

    // -------------------------------------------------------------------------
    // 6. Mixed valid and invalid vehicle rows — partial persistence
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km
MIX-GOOD-01,ENG-MIX-01,CHS-MIX-01,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
MIX-BAD-02,,CHS-MIX-02,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
MIX-GOOD-03,ENG-MIX-03,CHS-MIX-03,Mitsubishi,L200,2021,Pickup,Field Support,Active,Diesel,50000
CSV);

    $result = $svc->import($csv, 'vehicle');
    expect($result['total_rows'] === 3,     '6a. Mixed batch: 3 total rows');
    expect($result['imported_count'] === 2, '6b. Mixed batch: 2 valid rows imported');
    expect($result['failed_count'] === 1,   '6c. Mixed batch: 1 invalid row rejected');
    expect(Vehicle::where('plate_number', 'MIX-GOOD-01')->exists(), '6d. MIX-GOOD-01 persisted');
    expect(Vehicle::where('plate_number', 'MIX-GOOD-03')->exists(), '6e. MIX-GOOD-03 persisted');
    expect(! Vehicle::where('plate_number', 'MIX-BAD-02')->exists(), '6f. MIX-BAD-02 NOT persisted');

    // -------------------------------------------------------------------------
    // 7. Valid driver rows — imported correctly
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
employee_id,first_name,last_name,NID,contact_phone,email,blood_group,license_number,license_class,license_expiry,medical_clearance_expiry,emergency_contact_name,emergency_contact_phone,status,notes
DRV-IMP-001,Rafiqul,Islam,NID-IMP-001,01712345678,rafiq@test.com,B+,LIC-IMP-001,Heavy,2027-06-30,2026-12-31,Shahida Islam,01898765432,Active,
DRV-IMP-002,Motiur,Rahman,NID-IMP-002,01887654321,,O+,LIC-IMP-002,Medium,2026-09-15,2026-11-30,,,Active,Part-time
CSV);

    $result = $svc->import($csv, 'driver');
    expect($result['total_rows'] === 2,     '7a. Driver import: 2 total rows');
    expect($result['imported_count'] === 2, '7b. Driver import: 2 rows imported');
    expect($result['failed_count'] === 0,   '7c. Driver import: 0 failures');
    expect(Driver::where('NID', 'NID-IMP-001')->exists(), '7d. NID-IMP-001 driver persisted');
    expect(Driver::where('NID', 'NID-IMP-002')->exists(), '7e. NID-IMP-002 driver persisted');

    // -------------------------------------------------------------------------
    // 8. Invalid driver rows — various validation failures
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
employee_id,first_name,last_name,NID,contact_phone,email,blood_group,license_number,license_class,license_expiry,medical_clearance_expiry,emergency_contact_name,emergency_contact_phone,status,notes
,Rafiqul,Islam,NID-BAD-001,01712345678,,B+,LIC-BAD-001,Heavy,2027-06-30,2026-12-31,,, Active,
DRV-BAD-002,Rafiqul,Islam,,01712345678,,B+,LIC-BAD-002,Heavy,2027-06-30,2026-12-31,,,Active,
DRV-BAD-003,Rafiqul,Islam,NID-BAD-003,01712345678,not-an-email,,LIC-BAD-003,Heavy,2027-06-30,2026-12-31,,,Active,
DRV-BAD-004,Rafiqul,Islam,NID-BAD-004,01712345678,,C+,LIC-BAD-004,Heavy,2027-06-30,2026-12-31,,,Active,
DRV-BAD-005,Rafiqul,Islam,NID-BAD-005,01712345678,,,LIC-BAD-005,SuperHeavy,2027-06-30,2026-12-31,,,Active,
DRV-BAD-006,Rafiqul,Islam,NID-BAD-006,01712345678,,,LIC-BAD-006,Heavy,not-a-date,2026-12-31,,,Active,
CSV);

    $result = $svc->import($csv, 'driver');
    expect($result['total_rows'] === 6,     '8a. Invalid driver batch: 6 total rows');
    expect($result['imported_count'] === 0, '8b. Invalid driver batch: 0 imported');
    expect($result['failed_count'] === 6,   '8c. Invalid driver batch: 6 failures');

    $errors = collect($result['errors'])->keyBy('row');
    expect(isset($errors[2]) && collect($errors[2]['reasons'])->contains(fn($r) => str_contains($r, 'employee_id')),
        '8d. Row 2: missing employee_id reported');
    expect(isset($errors[3]) && collect($errors[3]['reasons'])->contains(fn($r) => str_contains($r, 'NID')),
        '8e. Row 3: missing NID reported');
    expect(isset($errors[4]) && collect($errors[4]['reasons'])->contains(fn($r) => str_contains($r, 'email')),
        '8f. Row 4: invalid email reported');
    expect(isset($errors[5]) && collect($errors[5]['reasons'])->contains(fn($r) => str_contains($r, 'blood_group')),
        '8g. Row 5: invalid blood_group C+ reported');
    expect(isset($errors[6]) && collect($errors[6]['reasons'])->contains(fn($r) => str_contains($r, 'license_class')),
        '8h. Row 6: invalid license_class SuperHeavy reported');

    // -------------------------------------------------------------------------
    // 9. Duplicate NID within file — second rejected, first imported
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
employee_id,first_name,last_name,NID,contact_phone,email,blood_group,license_number,license_class,license_expiry,medical_clearance_expiry,emergency_contact_name,emergency_contact_phone,status,notes
DRV-DUP-01,A,B,NID-DUP-01,01700000001,,A+,LIC-DUP-01,Light,2027-06-30,2026-12-31,,,Active,
DRV-DUP-02,C,D,NID-DUP-01,01700000002,,A+,LIC-DUP-02,Light,2027-06-30,2026-12-31,,,Active,
CSV);

    $result = $svc->import($csv, 'driver');
    expect($result['imported_count'] === 1, '9a. Driver within-file NID duplicate: 1 imported');
    expect($result['failed_count'] === 1,   '9b. Driver within-file NID duplicate: 1 rejected');

    // -------------------------------------------------------------------------
    // 10. Duplicate NID against existing DB record — rejected
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
employee_id,first_name,last_name,NID,contact_phone,email,blood_group,license_number,license_class,license_expiry,medical_clearance_expiry,emergency_contact_name,emergency_contact_phone,status,notes
DRV-DBDUP-01,A,B,NID-IMP-001,01700000099,,A+,LIC-DBDUP-01,Light,2027-06-30,2026-12-31,,,Active,
CSV);

    $result = $svc->import($csv, 'driver');
    expect($result['imported_count'] === 0, '10a. Driver DB-duplicate NID rejected: 0 imported');
    expect(
        collect($result['errors'][0]['reasons'] ?? [])->contains(fn($r) => str_contains($r, 'already exists')),
        '10b. Error message mentions already exists in database'
    );

    // -------------------------------------------------------------------------
    // 11. Dry run — valid rows NOT persisted
    // -------------------------------------------------------------------------
    $countBefore = Vehicle::count();
    $csv = writeTmpCsv(<<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km
DRY-001,ENG-DRY-001,CHS-DRY-001,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
CSV);

    $result = $svc->import($csv, 'vehicle', ['dry_run' => true]);
    expect($result['imported_count'] === 1, '11a. Dry run: 1 would-be-imported');
    expect(Vehicle::count() === $countBefore, '11b. Dry run: DB count unchanged (not persisted)');

    // -------------------------------------------------------------------------
    // 12. BOM-prefixed CSV handled correctly
    // -------------------------------------------------------------------------
    $bomCsv = writeTmpCsv("\xEF\xBB\xBF" . <<<CSV
plate_number,engine_number,chassis_number,make,model,year,vehicle_type,department,lifecycle_state,fuel_type,odometer_km
BOM-001,ENG-BOM-001,CHS-BOM-001,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
CSV);

    $result = $svc->import($bomCsv, 'vehicle');
    expect($result['imported_count'] === 1, '12. BOM-prefixed UTF-8 CSV parsed correctly');

    // -------------------------------------------------------------------------
    // 13. Case-insensitive header normalization
    // -------------------------------------------------------------------------
    $csv = writeTmpCsv(<<<CSV
Plate_Number,Engine_Number,Chassis_Number,Make,Model,Year,Vehicle_Type,Department,Lifecycle_State,Fuel_Type,Odometer_KM
CASE-001,ENG-CASE-001,CHS-CASE-001,Toyota,Hiace,2022,Van,Operations,Active,Diesel,10000
CSV);

    $result = $svc->import($csv, 'vehicle');
    expect($result['imported_count'] === 1, '13. Case-insensitive header normalization works');

    // -------------------------------------------------------------------------
    // 14. Unsupported type returns error
    // -------------------------------------------------------------------------
    // On Windows /dev/null doesn't exist — use a real temp file
    $nullCsv = writeTmpCsv("placeholder");
    $result = $svc->import($nullCsv, 'invoice');
    expect(
        ! empty($result['errors']) && collect($result['errors'][0]['reasons'] ?? [])->contains(fn($r) => str_contains($r, 'invoice')),
        '14. Unsupported type returns structured error'
    );

    echo "\n✓ All {$checks} import checks passed.\n";

} finally {
    // Cleanup temp CSV files
    foreach ($tmpFiles as $f) {
        @unlink($f);
    }

    // Teardown temp DB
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
