<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;

/**
 * DispatchService
 *
 * Central domain service responsible for validating and executing vehicle
 * dispatch operations.  All business rules for dispatch eligibility are
 * encapsulated here — controllers and jobs must NOT duplicate this logic.
 */
class DispatchService
{
    /**
     * Errors collected during the last canDispatch() check.
     * Callers can inspect this array to surface user-facing messages.
     *
     * @var array<string>
     */
    protected array $errors = [];

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Determine whether the given vehicle can be dispatched with the given
     * driver at this moment.
     *
     * Business rules evaluated (in order):
     *   1. Vehicle exists and lifecycle_state === 'Active'
     *   2. Vehicle has no currently active trip (In Progress or Scheduled)
     *   3. Vehicle insurance has not expired
     *   4. Vehicle registration has not expired
     *   5. Driver exists and status === 'Active'
     *   6. Driver license has not expired
     *   7. Driver medical clearance has not expired
     *   8. Driver has no ongoing (In Progress) trip in another vehicle
     *
     * @param  string  $vehicleId   MongoDB _id of the vehicle
     * @param  string  $driverId    MongoDB _id of the driver
     * @return bool    true if dispatch is permitted, false otherwise
     */
    public function canDispatch(string $vehicleId, string $driverId): bool
    {
        $this->errors = [];

        $vehicle = Vehicle::find($vehicleId);
        $driver  = Driver::find($driverId);

        // --- Rule 1: Vehicle must exist and be Active ----------------------
        if (! $vehicle) {
            $this->errors[] = 'Vehicle not found.';
            return false;
        }

        if ($vehicle->lifecycle_state !== Vehicle::LIFECYCLE_ACTIVE) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] is not Active "
                . "(current state: {$vehicle->lifecycle_state}).";
        }

        // Feature 11: maintenance grace periods are a hard dispatch rule.
        if (app(\App\Services\MaintenanceThresholdService::class)->shouldBlockDispatch($vehicle)) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] has overdue maintenance beyond the permitted grace period.";
        }

        if (\App\Models\WorkOrder::where('vehicle_id', $vehicleId)->whereIn('status', [\App\Models\WorkOrder::STATUS_ASSIGNED, \App\Models\WorkOrder::STATUS_IN_PROGRESS])->exists()) {
            $this->errors[] = 'Vehicle has an assigned or in-progress repair.';
        }
        if (\App\Models\Tire::where('vehicle_id', $vehicleId)->where('status', 'Installed')->where('replacement_required', true)->exists()) {
            $this->errors[] = 'An installed tire requires replacement.';
        }

        // --- Rule 2: Vehicle must have no active trip ----------------------
        $activeVehicleTrip = Trip::where('vehicle_id', $vehicleId)
            ->whereIn('status', [Trip::STATUS_IN_PROGRESS, Trip::STATUS_SCHEDULED])
            ->exists();

        if ($activeVehicleTrip) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] already has an active trip.";
        }

        // --- Rule 3: Insurance expiry -------------------------------------
        if ($vehicle->insurance_expiry && Carbon::parse($vehicle->insurance_expiry)->isPast()) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] insurance expired on "
                . Carbon::parse($vehicle->insurance_expiry)->toDateString() . '.';
        }

        // --- Rule 4: Registration expiry ----------------------------------
        if ($vehicle->registration_expiry && Carbon::parse($vehicle->registration_expiry)->isPast()) {
            $this->errors[] = "Vehicle [{$vehicle->plate_number}] registration expired on "
                . Carbon::parse($vehicle->registration_expiry)->toDateString() . '.';
        }

        // --- Rule 5: Driver must exist and be Active ----------------------
        if (! $driver) {
            $this->errors[] = 'Driver not found.';
            return false;
        }

        if ($driver->status !== Driver::STATUS_ACTIVE) {
            $this->errors[] = "Driver status is [{$driver->status}] — must be Active.";
        }

        // --- Rule 6: Driver license expiry --------------------------------
        if ($driver->license_expiry && Carbon::parse($driver->license_expiry)->isPast()) {
            $this->errors[] = 'Driver license expired on '
                . Carbon::parse($driver->license_expiry)->toDateString() . '.';
        }

        // --- Rule 7: Medical clearance expiry -----------------------------
        if ($driver->medical_clearance_expiry && Carbon::parse($driver->medical_clearance_expiry)->isPast()) {
            $this->errors[] = 'Driver medical clearance expired on '
                . Carbon::parse($driver->medical_clearance_expiry)->toDateString() . '.';
        }

        // --- Rule 8: Driver must not be on another active trip ------------
        $activeDriverTrip = Trip::where('driver_id', $driverId)
            ->where('status', Trip::STATUS_IN_PROGRESS)
            ->exists();

        if ($activeDriverTrip) {
            $this->errors[] = 'Driver is currently on another trip.';
        }

        return empty($this->errors);
    }

    /**
     * Execute a confirmed dispatch: creates the Trip record, updates the
     * vehicle lifecycle state, and writes an audit log entry.
     *
     * @param  string  $vehicleId
     * @param  string  $driverId
     * @param  array   $tripData   Validated data from the dispatch form
     * @return Trip                The newly created Trip document
     *
     * @throws \RuntimeException   When dispatch eligibility rules are not met
     */
    public function dispatch(string $vehicleId, string $driverId, array $tripData): Trip
    {
        if (! $this->canDispatch($vehicleId, $driverId)) {
            throw new \RuntimeException(
                'Dispatch not allowed: ' . implode(' | ', $this->errors)
            );
        }

        // Create the Trip document
        $trip = Trip::create(array_merge($tripData, [
            'vehicle_id'     => $vehicleId,
            'driver_id'      => $driverId,
            'status'         => Trip::STATUS_SCHEDULED,
            'authorized_by'  => auth()->id(),
        ]));

        // Update vehicle lifecycle to reflect outbound status
        Vehicle::where('_id', $vehicleId)->update([
            'lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE, // remains Active; trip tracks state
        ]);

        // Persist audit trail
        AuditLog::record(
            action:   'trip.dispatched',
            entity:   'Trip',
            entityId: (string) $trip->getKey(),
            before:   null,
            after:    $trip->toArray()
        );

        return $trip;
    }

    /**
     * Return validation errors collected during the last canDispatch() call.
     *
     * @return array<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
