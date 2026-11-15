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
 * Encapsulates all domain validation rules governing vehicle dispatch eligibility.
 * Features 1 & 2 Enforcement:
 * - Feature 1: A vehicle cannot be dispatched while In Maintenance or Retired, or with expired insurance.
 * - Feature 2: A driver with an expired license or medical clearance cannot receive a trip dispatch.
 */
class DispatchService
{
    protected array $errors = [];

    /**
     * Determine whether a vehicle can be dispatched with a specific driver.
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

        // 1. Feature 1: Vehicle existence & lifecycle state
        if (! $vehicle) {
            $this->errors[] = 'Specified vehicle does not exist in registry.';
            return false;
        }

        if ($vehicle->lifecycle_state !== Vehicle::LIFECYCLE_ACTIVE) {
            $this->errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] is currently [{$vehicle->lifecycle_state}]. Vehicles can only be dispatched when Active.";
        }

        $maintenance = app(MaintenanceThresholdService::class)->evaluate($vehicle);
        if ($maintenance['blocked']) $this->errors[] = 'Dispatch blocked: ' . implode('; ', $maintenance['messages']);
        if (\App\Models\WorkOrder::where('vehicle_id', $vehicleId)->whereIn('status', [
            \App\Models\WorkOrder::STATUS_ASSIGNED, \App\Models\WorkOrder::STATUS_IN_PROGRESS,
        ])->exists()) $this->errors[] = 'Dispatch blocked: repair work is assigned or in progress.';
        if (\App\Models\Tire::where('vehicle_id', $vehicleId)->where('status', 'Installed')
            ->where('replacement_required', true)->exists()) $this->errors[] = 'Dispatch blocked: an installed tire requires replacement.';

        // 2. Active trip check on vehicle
        $activeVehicleTrip = Trip::where('vehicle_id', $vehicleId)
            ->whereIn('status', [Trip::STATUS_IN_PROGRESS, Trip::STATUS_SCHEDULED])
            ->exists();

        if ($activeVehicleTrip) {
            $this->errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] is already assigned to an ongoing/scheduled trip.";
        }

        // 3. Feature 1: Insurance Expiry
        if ($vehicle->insurance_expiry && Carbon::parse($vehicle->insurance_expiry)->isPast()) {
            $this->errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] insurance expired on " . Carbon::parse($vehicle->insurance_expiry)->format('d M Y') . ".";
        }

        // 4. Registration Expiry
        if ($vehicle->registration_expiry && Carbon::parse($vehicle->registration_expiry)->isPast()) {
            $this->errors[] = "Dispatch Blocked: Vehicle [{$vehicle->plate_number}] road registration has expired.";
        }

        // 5. Feature 2: Driver compliance vault & license check
        if (! $driver) {
            $this->errors[] = 'Specified driver profile does not exist.';
            return false;
        }

        if (! $driver->isEligibleForDispatch()) {
            foreach ($driver->getComplianceIssues() as $complianceIssue) {
                $this->errors[] = "Dispatch Blocked: " . $complianceIssue;
            }
        }

        // 6. Driver concurrent trip check
        $activeDriverTrip = Trip::where('driver_id', $driverId)
            ->where('status', Trip::STATUS_IN_PROGRESS)
            ->exists();

        if ($activeDriverTrip) {
            $this->errors[] = "Dispatch Blocked: Driver [{$driver->full_name}] is currently executing another in-progress trip.";
        }

        return empty($this->errors);
    }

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

        return $trip;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
