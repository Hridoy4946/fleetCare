<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

/**
 * MaintenanceThresholdService
 *
 * Encapsulates all business rules for determining when a vehicle is due for
 * preventive maintenance based on odometer readings, time intervals, or
 * active work-order counts.
 */
class MaintenanceThresholdService
{
    /**
     * Default km interval before a service alert is raised (5 000 km warning
     * before the actual next_service_km threshold).
     */
    public const WARNING_BUFFER_KM = 5_000;

    /**
     * Maximum number of open work orders before a vehicle is flagged as
     * over-committed to the workshop.
     */
    public const MAX_CONCURRENT_WORK_ORDERS = 2;

    // -----------------------------------------------------------------------
    // Core eligibility check
    // -----------------------------------------------------------------------

    /**
     * Check whether a vehicle has crossed (or is approaching) its scheduled
     * service odometer threshold.
     *
     * @param  string  $vehicleId   MongoDB _id of the vehicle to check
     * @return bool    true when the vehicle is AT or BEYOND next_service_km
     */
    public function checkMileageThreshold(string $vehicleId): bool
    {
        $vehicle = Vehicle::find($vehicleId);

        if (! $vehicle) {
            return false;
        }

        // If next_service_km is not configured, we cannot evaluate — return false
        if (is_null($vehicle->next_service_km)) {
            return false;
        }

        return (float) $vehicle->odometer_km >= (float) $vehicle->next_service_km;
    }

    /**
     * Check whether the vehicle is approaching the service threshold (within
     * WARNING_BUFFER_KM km before next_service_km).
     *
     * Useful for surfacing "upcoming service" notices on the dashboard without
     * yet triggering a mandatory hold.
     *
     * @param  string  $vehicleId
     * @return bool
     */
    public function isApproachingThreshold(string $vehicleId): bool
    {
        $vehicle = Vehicle::find($vehicleId);

        if (! $vehicle || is_null($vehicle->next_service_km)) {
            return false;
        }

        $odo    = (float) $vehicle->odometer_km;
        $target = (float) $vehicle->next_service_km;

        // Within the warning buffer but not yet past the threshold
        return $odo >= ($target - self::WARNING_BUFFER_KM) && $odo < $target;
    }

    // -----------------------------------------------------------------------
    // Fleet-wide scan helpers
    // -----------------------------------------------------------------------

    /**
     * Return all vehicles that have exceeded their service threshold.
     * Used by the nightly maintenance alert console command.
     *
     * @return \Illuminate\Support\Collection<Vehicle>
     */
    public function getOverdueVehicles(): Collection
    {
        return Vehicle::whereNotNull('next_service_km')
            ->whereRaw(['$expr' => ['$gte' => ['$odometer_km', '$next_service_km']]])
            ->get();
    }

    /**
     * Return all vehicles approaching (but not yet exceeding) their threshold.
     *
     * @return \Illuminate\Support\Collection<Vehicle>
     */
    public function getApproachingVehicles(): Collection
    {
        return Vehicle::whereNotNull('next_service_km')
            ->get()
            ->filter(fn (Vehicle $v) => $this->isApproachingThreshold((string) $v->getKey()));
    }

    // -----------------------------------------------------------------------
    // Work-order concurrency check
    // -----------------------------------------------------------------------

    /**
     * Returns true when the vehicle already has too many open work orders.
     *
     * @param  string  $vehicleId
     * @return bool
     */
    public function isOverCommitted(string $vehicleId): bool
    {
        $openCount = WorkOrder::where('vehicle_id', $vehicleId)
            ->whereIn('status', [
                WorkOrder::STATUS_APPROVED,
                WorkOrder::STATUS_IN_PROGRESS,
            ])
            ->count();

        return $openCount >= self::MAX_CONCURRENT_WORK_ORDERS;
    }

    // -----------------------------------------------------------------------
    // Automatic next-service projection
    // -----------------------------------------------------------------------

    /**
     * Project and persist the next service odometer reading after a work order
     * of scope 'Preventive' is marked Completed.
     *
     * Default service interval: 10 000 km.
     *
     * @param  string  $vehicleId
     * @param  float   $serviceIntervalKm   Defaults to 10 000
     */
    public function advanceServiceThreshold(string $vehicleId, float $serviceIntervalKm = 10_000): void
    {
        $vehicle = Vehicle::find($vehicleId);

        if (! $vehicle) {
            return;
        }

        $before = $vehicle->only(['odometer_km', 'last_service_km', 'next_service_km']);

        $vehicle->last_service_km = $vehicle->odometer_km;
        $vehicle->next_service_km = $vehicle->odometer_km + $serviceIntervalKm;
        $vehicle->save();

        AuditLog::record(
            action:   'vehicle.service_threshold_advanced',
            entity:   'Vehicle',
            entityId: (string) $vehicle->getKey(),
            before:   $before,
            after:    $vehicle->only(['odometer_km', 'last_service_km', 'next_service_km'])
        );
    }
}

