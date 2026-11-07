<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

class MaintenanceThresholdService
{
    public const WARNING_BUFFER_KM = 5_000;
    public const MAX_CONCURRENT_WORK_ORDERS = 2;

    public function checkMileageThreshold(string $vehicleId): bool
    {
        $vehicle = Vehicle::find($vehicleId);

        if (! $vehicle || is_null($vehicle->next_service_km)) {
            return false;
        }

        return (float) $vehicle->odometer_km >= (float) $vehicle->next_service_km;
    }

    public function isApproachingThreshold(string $vehicleId): bool
    {
        $vehicle = Vehicle::find($vehicleId);

        if (! $vehicle || is_null($vehicle->next_service_km)) {
            return false;
        }

        $odo    = (float) $vehicle->odometer_km;
        $target = (float) $vehicle->next_service_km;

        return $odo >= ($target - self::WARNING_BUFFER_KM) && $odo < $target;
    }

    public function getOverdueVehicles(): Collection
    {
        return Vehicle::whereNotNull('next_service_km')
            ->whereRaw(['$expr' => ['$gte' => ['$odometer_km', '$next_service_km']]])
            ->get();
    }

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

