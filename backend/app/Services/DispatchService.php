<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Services\Exceptions\DispatchBlocked;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * DispatchService
 *
 * Encapsulates all domain validation rules governing vehicle dispatch eligibility.
 */
class DispatchService
{
    protected array $errors = [];

    /**
     * Determine whether a vehicle can be dispatched with a specific driver.
     *
     * Evaluates strict dispatch-blocking rules:
     * 1. Vehicle existence & Active lifecycle state
     * 2. Absence of concurrent active trips for the vehicle
     * 3. Vehicle insurance validity
     * 4. Vehicle registration validity
     * 5. Driver existence & Active status
     * 6. Driver license expiration check
     * 7. Driver medical clearance expiration check
     * 8. Driver concurrent trip assignment check
     *
     * @param  string  $vehicleId
     * @param  string  $driverId
     * @return bool
     */
    public function canDispatch(string $vehicleId, string $driverId): bool
    {
        $this->errors = [];

        $vehicle = Vehicle::find($vehicleId);
        $driver  = Driver::find($driverId);

        // 1. Vehicle existence & lifecycle state
        if (! $vehicle) {
            $this->errors[] = 'Specified vehicle does not exist.';
            return false;
        }

        if ($vehicle->lifecycle_state !== Vehicle::LIFECYCLE_ACTIVE) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] is not available (Current status: {$vehicle->lifecycle_state}).";
        }

        // 2. No active trip on vehicle
        $activeVehicleTrip = Trip::where('vehicle_id', $vehicleId)
            ->whereIn('status', [Trip::STATUS_IN_PROGRESS, Trip::STATUS_SCHEDULED])
            ->exists();

        if ($activeVehicleTrip) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] is currently assigned to another active trip.";
        }

        // 3. Insurance Expiry
        if ($vehicle->insurance_expiry && Carbon::parse($vehicle->insurance_expiry)->isPast()) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] insurance expired on " . Carbon::parse($vehicle->insurance_expiry)->toDateString() . ".";
        }

        // 4. Registration Expiry
        if ($vehicle->registration_expiry && Carbon::parse($vehicle->registration_expiry)->isPast()) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] road registration has expired.";
        }

        // 5. Driver existence & status
        if (! $driver) {
            $this->errors[] = 'Specified driver profile does not exist.';
            return false;
        }

<<<<<<< Updated upstream
        if ($driver->status !== Driver::STATUS_ACTIVE) {
            $this->errors[] = "Driver status is [{$driver->status}] — must be Active.";
=======
        foreach ($driver->getComplianceIssues() as $complianceIssue) {
            $this->errors[] = 'Dispatch Blocked: ' . $complianceIssue;
>>>>>>> Stashed changes
        }

        // 6. License Expiry
        if ($driver->license_expiry && Carbon::parse($driver->license_expiry)->isPast()) {
            $this->errors[] = 'Driver commercial driver license has expired.';
        }

        // 7. Medical Clearance Expiry
        if ($driver->medical_clearance_expiry && Carbon::parse($driver->medical_clearance_expiry)->isPast()) {
            $this->errors[] = 'Driver mandatory medical clearance certificate has expired.';
        }

        // 8. Driver concurrent trip check
        $activeDriverTrip = Trip::where('driver_id', $driverId)
            ->where('status', Trip::STATUS_IN_PROGRESS)
            ->exists();

        if ($activeDriverTrip) {
            $this->errors[] = 'Driver is currently executing an in-progress trip.';
        }

        return empty($this->errors);
    }

<<<<<<< Updated upstream
    /**
     * Dispatch the trip if validation passes.
     */
    public function dispatch(string $vehicleId, string $driverId, array $tripData): Trip
    {
        if (! $this->canDispatch($vehicleId, $driverId)) {
            throw new \RuntimeException(
                'Dispatch prohibited: ' . implode(' | ', $this->errors)
            );
        }

        $trip = Trip::create(array_merge($tripData, [
            'vehicle_id'    => $vehicleId,
            'driver_id'     => $driverId,
            'status'        => Trip::STATUS_SCHEDULED,
            'authorized_by' => auth()->id(),
        ]));

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action:   'trip.dispatched',
                entity:   'Trip',
                entityId: (string) $trip->getKey(),
                before:   null,
                after:    $trip->toArray()
            );
        }
=======
    /** Create the trip and its audit entry in the same MongoDB transaction. */
    public function dispatch(string $vehicleId, string $driverId, array $tripData): Trip
    {
        $connection = DB::connection('mongodb');
        $assign = function () use ($vehicleId, $driverId, $tripData): Trip {
            // Write to the shared resource documents before checking availability.
            // Concurrent assignments touching the same vehicle or driver conflict.
            Vehicle::whereKey($vehicleId)->increment('dispatch_revision');
            $schedules = app(DriverScheduleService::class);
            $schedules->lockDriver($driverId);

            if (! $this->canDispatch($vehicleId, $driverId)) {
                throw new DispatchBlocked($this->errors);
            }
            $departure = Carbon::parse($tripData['scheduled_time']);
            $arrival = Carbon::parse($tripData['scheduled_end_time']);
            if ($departure->lte(now()) || $arrival->lte($departure)) {
                throw new DispatchBlocked(['Select a future departure and an arrival after departure.']);
            }
            $issues = $schedules->conflicts($driverId, $departure, $arrival, true);
            if ($issues) {
                throw new DispatchBlocked($issues);
            }

            $trip = Trip::create(array_merge($tripData, [
                'vehicle_id' => $vehicleId,
                'driver_id' => $driverId,
                'status' => Trip::STATUS_SCHEDULED,
                'authorized_by' => auth()->id(),
            ]));

            AuditLog::record('trip.dispatched', 'Trip', (string) $trip->getKey(), null, $trip->toArray());
>>>>>>> Stashed changes

            return $trip;
        };

        // A client booking already wraps its claim, trip, and tracking in a transaction.
        return $connection->getSession()?->isInTransaction() ? $assign() : $connection->transaction($assign, attempts: 3);
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}

