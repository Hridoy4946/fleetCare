<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * BulkFleetImportService
 *
 * Feature 19 — Bulk Asset & Fleet Data Import Processor with Validation
 *
 * Parses uploaded CSV files for Vehicles or Drivers, validates every row
 * independently (required fields, enum values, duplicates within the file and
 * against existing MongoDB records), persists all valid rows, and returns a
 * structured summary with per-row failure details.
 *
 * No external packages required — uses PHP's native fgetcsv().
 * Excel (.xlsx) is intentionally not supported (no phpspreadsheet installed);
 * callers should surface an "unsupported format" message.
 */
class BulkFleetImportService
{
    // -------------------------------------------------------------------------
    // Supported import types
    // -------------------------------------------------------------------------

    public const TYPE_VEHICLE = 'vehicle';
    public const TYPE_DRIVER  = 'driver';

    public const SUPPORTED_TYPES = [self::TYPE_VEHICLE, self::TYPE_DRIVER];

    // -------------------------------------------------------------------------
    // Vehicle CSV column headers (case-insensitive after normalization)
    // -------------------------------------------------------------------------

    public const VEHICLE_HEADERS = [
        'plate_number',         // required, unique
        'engine_number',        // required, unique
        'chassis_number',       // required, unique
        'make',                 // required
        'model',                // required
        'year',                 // required, integer 1980–(current+1)
        'vehicle_type',         // required, enum
        'department',           // required, string
        'lifecycle_state',      // required, enum
        'fuel_type',            // required, enum
        'odometer_km',          // required, numeric >=0
        'fuel_capacity_l',      // optional, numeric >=0
        'acquisition_date',     // optional, date
        'insurance_expiry',     // optional, date
        'registration_expiry',  // optional, date
        'next_service_km',      // optional, numeric >=0
        'notes',                // optional, string
    ];

    // -------------------------------------------------------------------------
    // Driver CSV column headers
    // -------------------------------------------------------------------------

    public const DRIVER_HEADERS = [
        'employee_id',              // required, unique
        'first_name',               // required
        'last_name',                // required
        'NID',                      // required, unique
        'contact_phone',            // required
        'email',                    // optional, email
        'blood_group',              // optional, enum
        'license_number',           // required, unique
        'license_class',            // required, enum (Light|Medium|Heavy|Motorcycle)
        'license_expiry',           // required, date
        'medical_clearance_expiry', // required, date
        'emergency_contact_name',   // optional
        'emergency_contact_phone',  // optional
        'status',                   // required, enum
        'notes',                    // optional
    ];

    // -------------------------------------------------------------------------
    // Public entry point
    // -------------------------------------------------------------------------

    /**
     * Process an uploaded CSV file and import all valid rows.
     *
     * @param  string  $filePath  Absolute path to the uploaded file (temp path is fine)
     * @param  string  $type      'vehicle' or 'driver'
     * @param  array   $options   ['dry_run' => bool]
     * @return array{
     *   type: string,
     *   total_rows: int,
     *   imported_count: int,
     *   failed_count: int,
     *   errors: array<int, array{row: int, identifier: string, reasons: string[]}>
     * }
     */
    public function import(string $filePath, string $type, array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);

        // Validate type first (before parsing file)
        if (! in_array($type, self::SUPPORTED_TYPES, true)) {
            return [
                'type'           => $type,
                'total_rows'     => 0,
                'imported_count' => 0,
                'failed_count'   => 0,
                'errors'         => [['row' => 0, 'identifier' => '', 'reasons' => ["Unsupported import type [{$type}]."]]],
            ];
        }

        [$rows, $parseError] = $this->parseCsv($filePath);

        if ($parseError) {
            return [
                'type'           => $type,
                'total_rows'     => 0,
                'imported_count' => 0,
                'failed_count'   => 0,
                'errors'         => [['row' => 0, 'identifier' => 'file', 'reasons' => [$parseError]]],
            ];
        }

        $summary = match ($type) {
            self::TYPE_VEHICLE => $this->processVehicles($rows, $dryRun),
            self::TYPE_DRIVER  => $this->processDrivers($rows, $dryRun),
            default            => [
                'type'           => $type,
                'total_rows'     => 0,
                'imported_count' => 0,
                'failed_count'   => 0,
                'errors'         => [['row' => 0, 'identifier' => '', 'reasons' => ["Unsupported import type [{$type}]."]]],
            ],
        };

        $summary['type'] = $type;

        if (! $dryRun && $summary['imported_count'] > 0) {
            AuditLog::record(
                action:   "bulk_import.{$type}",
                entity:   $type === self::TYPE_VEHICLE ? 'Vehicle' : 'Driver',
                entityId: 'bulk',
                before:   null,
                after:    [
                    'imported_count' => $summary['imported_count'],
                    'failed_count'   => $summary['failed_count'],
                    'total_rows'     => $summary['total_rows'],
                ],
            );
        }

        return $summary;
    }

    // -------------------------------------------------------------------------
    // Sample CSV template generators
    // -------------------------------------------------------------------------

    /**
     * Return a sample CSV string for the given import type.
     */
    public function sampleCsv(string $type): string
    {
        return match ($type) {
            self::TYPE_VEHICLE => $this->vehicleSampleCsv(),
            self::TYPE_DRIVER  => $this->driverSampleCsv(),
            default            => '',
        };
    }

    private function vehicleSampleCsv(): string
    {
        $rows = [
            self::VEHICLE_HEADERS,
            [
                'ABC-1234', 'ENG-001', 'CHS-001', 'Toyota', 'Hiace', '2022',
                'Van', 'Logistics & Transport', 'Active', 'Diesel', '45000',
                '70', '2022-01-15', '2026-06-30', '2026-12-31', '55000', 'Main office van',
            ],
            [
                'XYZ-5678', 'ENG-002', 'CHS-002', 'Mitsubishi', 'L200', '2021',
                'Pickup', 'Field Support', 'Active', 'Diesel', '62000',
                '60', '2021-03-10', '2025-11-30', '2026-06-30', '70000', '',
            ],
        ];

        return $this->arrayToCsv($rows);
    }

    private function driverSampleCsv(): string
    {
        $rows = [
            self::DRIVER_HEADERS,
            [
                'EMP-001', 'Rafiqul', 'Islam', '1234567890123', '01712345678',
                'rafiq@example.com', 'B+', 'DL-2024-001', 'Heavy',
                '2027-06-30', '2026-12-31', 'Shahida Islam', '01898765432', 'Active', '',
            ],
            [
                'EMP-002', 'Motiur', 'Rahman', '9876543210987', '01887654321',
                '', 'O+', 'DL-2024-002', 'Medium',
                '2026-09-15', '2026-11-30', '', '', 'Active', 'Part-time driver',
            ],
        ];

        return $this->arrayToCsv($rows);
    }

    // -------------------------------------------------------------------------
    // Vehicle import pipeline
    // -------------------------------------------------------------------------

    private function processVehicles(array $rows, bool $dryRun): array
    {
        $errors        = [];
        $importedCount = 0;
        $seenPlates    = [];
        $seenEngines   = [];
        $seenChassis   = [];

        // Pre-load existing unique identifiers from DB for fast in-memory lookup
        $dbPlates  = Vehicle::pluck('plate_number')->map(fn ($v) => strtoupper(trim((string) $v)))->flip()->toArray();
        $dbEngines = Vehicle::pluck('engine_number')->map(fn ($v) => strtoupper(trim((string) $v)))->flip()->toArray();
        $dbChassis = Vehicle::pluck('chassis_number')->map(fn ($v) => strtoupper(trim((string) $v)))->flip()->toArray();

        foreach ($rows as $i => $row) {
            $rowNum  = $i + 2; // 1-based + header row
            $reasons = [];

            // Normalize
            $plate   = strtoupper(trim($row['plate_number'] ?? ''));
            $engine  = strtoupper(trim($row['engine_number'] ?? ''));
            $chassis = strtoupper(trim($row['chassis_number'] ?? ''));
            $make    = trim($row['make'] ?? '');
            $model   = trim($row['model'] ?? '');
            $yearRaw = trim($row['year'] ?? '');
            $vtype   = trim($row['vehicle_type'] ?? '');
            $dept    = trim($row['department'] ?? '');
            $state   = trim($row['lifecycle_state'] ?? '');
            $fuel    = trim($row['fuel_type'] ?? '');
            $odoRaw  = trim($row['odometer_km'] ?? '');

            // Required field checks
            if ($plate === '')  $reasons[] = 'plate_number is required';
            if ($engine === '') $reasons[] = 'engine_number is required';
            if ($chassis === '') $reasons[] = 'chassis_number is required';
            if ($make === '')   $reasons[] = 'make is required';
            if ($model === '')  $reasons[] = 'model is required';

            // Year
            $year = null;
            if ($yearRaw === '') {
                $reasons[] = 'year is required';
            } elseif (! is_numeric($yearRaw) || ($year = (int) $yearRaw) < 1980 || $year > (int) date('Y') + 1) {
                $reasons[] = "year [{$yearRaw}] must be an integer between 1980 and " . ((int) date('Y') + 1);
                $year = null;
            }

            // Enums
            if ($vtype === '') {
                $reasons[] = 'vehicle_type is required';
            } elseif (! in_array($vtype, Vehicle::VEHICLE_TYPES, true)) {
                $reasons[] = "vehicle_type [{$vtype}] must be one of: " . implode(', ', Vehicle::VEHICLE_TYPES);
            }

            if ($dept === '') {
                $reasons[] = 'department is required';
            }

            if ($state === '') {
                $reasons[] = 'lifecycle_state is required';
            } elseif (! in_array($state, Vehicle::LIFECYCLE_STATES, true)) {
                $reasons[] = "lifecycle_state [{$state}] must be one of: " . implode(', ', Vehicle::LIFECYCLE_STATES);
            }

            if ($fuel === '') {
                $reasons[] = 'fuel_type is required';
            } elseif (! in_array($fuel, Vehicle::FUEL_TYPES, true)) {
                $reasons[] = "fuel_type [{$fuel}] must be one of: " . implode(', ', Vehicle::FUEL_TYPES);
            }

            // Odometer
            $odometer = null;
            if ($odoRaw === '') {
                $reasons[] = 'odometer_km is required';
            } elseif (! is_numeric($odoRaw) || ($odometer = (float) $odoRaw) < 0) {
                $reasons[] = "odometer_km [{$odoRaw}] must be a non-negative number";
                $odometer = null;
            }

            // Optional numeric
            $fuelCap = null;
            if (($raw = trim($row['fuel_capacity_l'] ?? '')) !== '') {
                if (! is_numeric($raw) || (float) $raw < 0) {
                    $reasons[] = "fuel_capacity_l [{$raw}] must be a non-negative number";
                } else {
                    $fuelCap = (float) $raw;
                }
            }

            $nextServiceKm = null;
            if (($raw = trim($row['next_service_km'] ?? '')) !== '') {
                if (! is_numeric($raw) || (float) $raw < 0) {
                    $reasons[] = "next_service_km [{$raw}] must be a non-negative number";
                } else {
                    $nextServiceKm = (float) $raw;
                }
            }

            // Optional dates
            $acquisitionDate    = $this->parseOptionalDate($row['acquisition_date']    ?? '', 'acquisition_date', $reasons);
            $insuranceExpiry    = $this->parseOptionalDate($row['insurance_expiry']    ?? '', 'insurance_expiry', $reasons);
            $registrationExpiry = $this->parseOptionalDate($row['registration_expiry'] ?? '', 'registration_expiry', $reasons);

            // Duplicate check: within file
            if ($plate !== '') {
                if (isset($seenPlates[$plate])) {
                    $reasons[] = "Duplicate plate_number [{$plate}] in this file (first seen at row {$seenPlates[$plate]})";
                } else {
                    $seenPlates[$plate] = $rowNum;
                }
            }
            if ($engine !== '') {
                if (isset($seenEngines[$engine])) {
                    $reasons[] = "Duplicate engine_number [{$engine}] in this file (first seen at row {$seenEngines[$engine]})";
                } else {
                    $seenEngines[$engine] = $rowNum;
                }
            }
            if ($chassis !== '') {
                if (isset($seenChassis[$chassis])) {
                    $reasons[] = "Duplicate chassis_number [{$chassis}] in this file (first seen at row {$seenChassis[$chassis]})";
                } else {
                    $seenChassis[$chassis] = $rowNum;
                }
            }

            // Duplicate check: against DB
            if ($plate !== '' && isset($dbPlates[$plate])) {
                $reasons[] = "plate_number [{$plate}] already exists in the database";
            }
            if ($engine !== '' && isset($dbEngines[$engine])) {
                $reasons[] = "engine_number [{$engine}] already exists in the database";
            }
            if ($chassis !== '' && isset($dbChassis[$chassis])) {
                $reasons[] = "chassis_number [{$chassis}] already exists in the database";
            }

            if (! empty($reasons)) {
                $errors[] = ['row' => $rowNum, 'identifier' => $plate ?: "(row {$rowNum})", 'reasons' => $reasons];
                continue;
            }

            if (! $dryRun) {
                Vehicle::create(array_filter([
                    'plate_number'        => $plate,
                    'engine_number'       => $engine,
                    'chassis_number'      => $chassis,
                    'make'                => $make,
                    'model'               => $model,
                    'year'                => $year,
                    'vehicle_type'        => $vtype,
                    'department'          => $dept,
                    'lifecycle_state'     => $state,
                    'fuel_type'           => $fuel,
                    'odometer_km'         => $odometer,
                    'fuel_capacity_l'     => $fuelCap,
                    'next_service_km'     => $nextServiceKm,
                    'acquisition_date'    => $acquisitionDate,
                    'insurance_expiry'    => $insuranceExpiry,
                    'registration_expiry' => $registrationExpiry,
                    'notes'               => trim($row['notes'] ?? '') ?: null,
                    'lifecycle_history'   => [[
                        'from_state'      => 'Initial Registration',
                        'to_state'        => $state,
                        'reason'          => 'Bulk import — Feature 19',
                        'changed_by_name' => 'System Import',
                        'changed_by_id'   => null,
                        'timestamp'       => now()->toIso8601String(),
                    ]],
                ], fn ($v) => $v !== null));
            }

            $importedCount++;
        }

        return [
            'total_rows'     => count($rows),
            'imported_count' => $importedCount,
            'failed_count'   => count($errors),
            'errors'         => $errors,
        ];
    }

    // -------------------------------------------------------------------------
    // Driver import pipeline
    // -------------------------------------------------------------------------

    private function processDrivers(array $rows, bool $dryRun): array
    {
        $errors        = [];
        $importedCount = 0;
        $seenNids      = [];
        $seenLicenses  = [];
        $seenEmployees = [];

        // Pre-load existing unique identifiers from DB
        $dbNids      = Driver::pluck('NID')->map(fn ($v) => strtoupper(trim((string) $v)))->flip()->toArray();
        $dbLicenses  = Driver::pluck('license_number')->map(fn ($v) => strtoupper(trim((string) $v)))->flip()->toArray();
        $dbEmployees = Driver::pluck('employee_id')->map(fn ($v) => strtoupper(trim((string) $v)))->flip()->toArray();

        foreach ($rows as $i => $row) {
            $rowNum  = $i + 2; // 1-based + header row
            $reasons = [];

            $employeeId   = strtoupper(trim($row['employee_id'] ?? ''));
            $firstName    = trim($row['first_name'] ?? '');
            $lastName     = trim($row['last_name'] ?? '');
            $nid          = strtoupper(trim($row['NID'] ?? ''));
            $phone        = trim($row['contact_phone'] ?? '');
            $licenseNum   = strtoupper(trim($row['license_number'] ?? ''));
            $licenseClass = ucfirst(strtolower(trim($row['license_class'] ?? '')));
            $status       = trim($row['status'] ?? '');

            // Required checks
            if ($employeeId === '') $reasons[] = 'employee_id is required';
            if ($firstName === '')  $reasons[] = 'first_name is required';
            if ($lastName === '')   $reasons[] = 'last_name is required';
            if ($nid === '')        $reasons[] = 'NID is required';
            if ($phone === '')      $reasons[] = 'contact_phone is required';
            if ($licenseNum === '') $reasons[] = 'license_number is required';

            if ($licenseClass === '') {
                $reasons[] = 'license_class is required';
            } elseif (! in_array($licenseClass, array_keys(Driver::LICENSE_CLASSES), true)) {
                $reasons[] = "license_class [{$licenseClass}] must be one of: " . implode(', ', array_keys(Driver::LICENSE_CLASSES));
            }

            if ($status === '') {
                $reasons[] = 'status is required';
            } elseif (! in_array($status, Driver::STATUSES, true)) {
                $reasons[] = "status [{$status}] must be one of: " . implode(', ', Driver::STATUSES);
            }

            // Required dates
            $licenseExpiry    = $this->parseRequiredDate($row['license_expiry']           ?? '', 'license_expiry', $reasons);
            $medicalExpiry    = $this->parseRequiredDate($row['medical_clearance_expiry'] ?? '', 'medical_clearance_expiry', $reasons);

            // Optional fields
            $email       = trim($row['email'] ?? '');
            $bloodGroup  = trim($row['blood_group'] ?? '');

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $reasons[] = "email [{$email}] is not a valid email address";
            }

            if ($bloodGroup !== '' && ! in_array($bloodGroup, Driver::BLOOD_GROUPS, true)) {
                $reasons[] = "blood_group [{$bloodGroup}] must be one of: " . implode(', ', Driver::BLOOD_GROUPS);
            }

            // Duplicate check: within file
            if ($nid !== '') {
                if (isset($seenNids[$nid])) {
                    $reasons[] = "Duplicate NID [{$nid}] in this file (first seen at row {$seenNids[$nid]})";
                } else {
                    $seenNids[$nid] = $rowNum;
                }
            }
            if ($licenseNum !== '') {
                if (isset($seenLicenses[$licenseNum])) {
                    $reasons[] = "Duplicate license_number [{$licenseNum}] in this file (first seen at row {$seenLicenses[$licenseNum]})";
                } else {
                    $seenLicenses[$licenseNum] = $rowNum;
                }
            }
            if ($employeeId !== '') {
                if (isset($seenEmployees[$employeeId])) {
                    $reasons[] = "Duplicate employee_id [{$employeeId}] in this file (first seen at row {$seenEmployees[$employeeId]})";
                } else {
                    $seenEmployees[$employeeId] = $rowNum;
                }
            }

            // Duplicate check: against DB
            if ($nid !== '' && isset($dbNids[$nid])) {
                $reasons[] = "NID [{$nid}] already exists in the database";
            }
            if ($licenseNum !== '' && isset($dbLicenses[$licenseNum])) {
                $reasons[] = "license_number [{$licenseNum}] already exists in the database";
            }
            if ($employeeId !== '' && isset($dbEmployees[$employeeId])) {
                $reasons[] = "employee_id [{$employeeId}] already exists in the database";
            }

            if (! empty($reasons)) {
                $identifier = $nid ?: $employeeId ?: "(row {$rowNum})";
                $errors[] = ['row' => $rowNum, 'identifier' => $identifier, 'reasons' => $reasons];
                continue;
            }

            if (! $dryRun) {
                Driver::create(array_filter([
                    'employee_id'              => $employeeId,
                    'first_name'               => $firstName,
                    'last_name'                => $lastName,
                    'NID'                      => $nid,
                    'contact_phone'            => $phone,
                    'email'                    => $email ?: null,
                    'blood_group'              => $bloodGroup ?: null,
                    'license_number'           => $licenseNum,
                    'license_class'            => $licenseClass,
                    'license_expiry'           => $licenseExpiry,
                    'medical_clearance_expiry' => $medicalExpiry,
                    'emergency_contact_name'   => trim($row['emergency_contact_name'] ?? '') ?: null,
                    'emergency_contact_phone'  => trim($row['emergency_contact_phone'] ?? '') ?: null,
                    'status'                   => $status,
                    'notes'                    => trim($row['notes'] ?? '') ?: null,
                ], fn ($v) => $v !== null));
            }

            $importedCount++;
        }

        return [
            'total_rows'     => count($rows),
            'imported_count' => $importedCount,
            'failed_count'   => count($errors),
            'errors'         => $errors,
        ];
    }

    // -------------------------------------------------------------------------
    // CSV parsing
    // -------------------------------------------------------------------------

    /**
     * Parse a CSV file into an array of associative rows keyed by header names.
     * Returns [rows, errorMessage|null].
     *
     * @return array{0: array<int, array<string, string>>, 1: string|null}
     */
    private function parseCsv(string $filePath): array
    {
        if (! file_exists($filePath) || ! is_readable($filePath)) {
            return [[], "File not found or not readable: {$filePath}"];
        }

        $handle = fopen($filePath, 'r');
        if (! $handle) {
            return [[], 'Could not open file for reading.'];
        }

        // Skip UTF-8 BOM if present
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        // Read header row
        $rawHeaders = fgetcsv($handle, 0, ',');
        if ($rawHeaders === false || empty($rawHeaders)) {
            fclose($handle);
            return [[], 'CSV file is empty or header row is missing.'];
        }

        // Normalize headers: lowercase, trim, replace spaces with underscores
        $headers = array_map(
            fn (string $h) => strtolower(trim(str_replace([' ', '-'], '_', $h))),
            $rawHeaders
        );

        // Handle case where NID normalization may differ (keep 'NID' canonical)
        $nidIdx = array_search('nid', $headers, true);
        if ($nidIdx !== false) {
            $headers[$nidIdx] = 'NID';
        }

        $rows = [];
        $lineNum = 1;

        while (($csvRow = fgetcsv($handle, 0, ',')) !== false) {
            $lineNum++;

            // Skip blank rows
            if (count($csvRow) === 1 && trim($csvRow[0]) === '') {
                continue;
            }

            // Pad if fewer columns than headers
            while (count($csvRow) < count($headers)) {
                $csvRow[] = '';
            }

            $assoc = [];
            foreach ($headers as $idx => $header) {
                $assoc[$header] = $csvRow[$idx] ?? '';
            }

            $rows[] = $assoc;
        }

        fclose($handle);

        return [$rows, null];
    }

    // -------------------------------------------------------------------------
    // Date helpers
    // -------------------------------------------------------------------------

    private function parseOptionalDate(string $raw, string $field, array &$errors): ?Carbon
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->startOfDay();
        } catch (\Exception) {
            $errors[] = "{$field} [{$raw}] is not a valid date (use YYYY-MM-DD)";
            return null;
        }
    }

    private function parseRequiredDate(string $raw, string $field, array &$errors): ?Carbon
    {
        $raw = trim($raw);
        if ($raw === '') {
            $errors[] = "{$field} is required";
            return null;
        }

        return $this->parseOptionalDate($raw, $field, $errors);
    }

    // -------------------------------------------------------------------------
    // CSV serialization helper
    // -------------------------------------------------------------------------

    private function arrayToCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);
        return $csv;
    }
}
