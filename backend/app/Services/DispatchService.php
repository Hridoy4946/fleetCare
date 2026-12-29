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
 * Central domain service responsible for validating and executing vehicle
 * dispatch operations. All dispatch eligibility rules live here:
 * - Feature 1: vehicle must be Active with valid insurance/registration.
 * - Feature 2: driver with expired license or medical clearance is blocked.
 * - Features 10-12: open repairs, overdue maintenance beyond grace, and
 *   tires needing replacement block dispatch.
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

        // --- Rule 1 (Feature 1): Vehicle existence & lifecycle state -------
        if (! $vehicle) {
            $this->errors[] = 'Specified vehicle does not exist in registry.';
            return false;
        }

        $this->errors = $this->vehicleBlockers($vehicle);

        // --- Rules 5-7 (Feature 2): Driver compliance vault & license ----
        if (! $driver) {
            $this->errors[] = 'Specified driver profile does not exist.';
            return false;
        }

        foreach ($driver->getComplianceIssues() as $complianceIssue) {
            $this->errors[] = 'Dispatch Blocked: ' . $complianceIssue;
        }

        // --- Rule 8: Driver must not be on another active trip ------------
        $activeDriverTrip = Trip::where('driver_id', $driverId)
            ->where('status', Trip::STATUS_IN_PROGRESS)
            ->exists();

        if ($activeDriverTrip) {
            $this->errors[] = "Dispatch Blocked: Driver [{$driver->full_name}] is currently executing another in-progress trip.";
        }

        return empty($this->errors);
    }

    /**
     * Every reason the vehicle itself cannot be dispatched, independent of the driver.
     * The vehicle pages use this too, so they always agree with dispatch.
     *
     * @return array<string>
     */
    public function vehicleBlockers(Vehicle $vehicle): array
    {
        $errors = [];
        $vehicleId = (string) $vehicle->getKey();

        if ($vehicle->lifecycle_state !== Vehicle::LIFECYCLE_ACTIVE) {
            $errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] is currently [{$vehicle->lifecycle_state}]. Vehicles can only be dispatched when Active.";
        }

        // Feature 11: maintenance grace periods are a hard dispatch rule.
        if (app(\App\Services\MaintenanceThresholdService::class)->shouldBlockDispatch($vehicle)) {
            $errors[] = "Vehicle [{$vehicle->plate_number}] has overdue maintenance beyond the permitted grace period.";
        }

        if (\App\Models\WorkOrder::where('vehicle_id', $vehicleId)->whereIn('status', [\App\Models\WorkOrder::STATUS_ASSIGNED, \App\Models\WorkOrder::STATUS_IN_PROGRESS])->exists()) {
            $errors[] = 'Vehicle has an assigned or in-progress repair.';
        }
        if (\App\Models\Tire::where('vehicle_id', $vehicleId)->where('status', 'Installed')->where('replacement_required', true)->exists()) {
            $errors[] = 'An installed tire requires replacement.';
        }

        // --- Rule 2: Vehicle must have no active trip ----------------------
        $activeVehicleTrip = Trip::where('vehicle_id', $vehicleId)
            ->whereIn('status', [Trip::STATUS_IN_PROGRESS, Trip::STATUS_SCHEDULED])
            ->exists();

        if ($activeVehicleTrip) {
            $errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] is already assigned to an ongoing/scheduled trip.";
        }

        // --- Rule 3 (Feature 1 & 15): Insurance expiry ------------------------
        $expiredPolicy = app(InsuranceExpiryService::class)->getBlockingExpiredInsurancePolicy($vehicleId);
        if ($expiredPolicy) {
            $errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] insurance policy [{$expiredPolicy->policy_number}] expired on " . Carbon::parse($expiredPolicy->expiry_date)->format('d M Y') . ".";
        } elseif ($vehicle->insurance_expiry && Carbon::parse($vehicle->insurance_expiry)->isPast()) {
            $errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] insurance expired on " . Carbon::parse($vehicle->insurance_expiry)->format('d M Y') . ".";
        }

        // --- Rule 4: Registration expiry ----------------------------------
        if ($vehicle->registration_expiry && Carbon::parse($vehicle->registration_expiry)->isPast()) {
            $errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] road registration has expired.";
        }

        return $errors;
    }

    /** Create the trip and its audit entry in the same MongoDB transaction. */
    public function dispatch(string $vehicleId, string $driverId, array $tripData): Trip
    {
        $connection = DB::connection('mongodb');
        $assign = function () use ($vehicleId, $driverId, $tripData, $connection): Trip {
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

            $trip->forceFill(['waybill' => app(WaybillService::class)->snapshot($trip)])->save();
            // Includes the outer client-booking transaction; no PDF for a rollback.
            $tripId = (string) $trip->getKey();
            $connection->afterCommit(static function () use ($tripId): void {
                try {
                    app(WaybillService::class)->generate(Trip::findOrFail($tripId));
                } catch (\Throwable $error) {
                    report($error); // A PDF failure must not undo a committed trip.
                    if (app()->bound('request') && request()->hasSession()) {
                        request()->session()->flash('warning', 'Trip dispatched, but the waybill PDF could not be generated.');
                    }
                }
            });

            AuditLog::record('trip.dispatched', 'Trip', (string) $trip->getKey(), null, $trip->toArray());

            return $trip;
        };

        // A client booking already wraps its claim, trip, and tracking in a transaction.
        return $connection->getSession()?->isInTransaction() ? $assign() : $connection->transaction($assign, attempts: 3);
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
