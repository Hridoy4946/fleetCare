<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * InsuranceExpiryService
 *
 * Monitors insurance and registration expiry dates across the fleet and
 * surfaces alerts both programmatically (for controllers) and via the
 * scheduled console job.
 */
class InsuranceExpiryService
{
    /**
     * Days before expiry at which a WARNING alert is raised.
     */
    public const WARNING_DAYS = 30;

    /**
     * Days before expiry at which a CRITICAL alert is raised.
     */
    public const CRITICAL_DAYS = 7;

    // -----------------------------------------------------------------------
    // Single-vehicle checks
    // -----------------------------------------------------------------------

    /**
     * Returns the number of days until this vehicle's insurance expires.
     * Returns a negative integer if already expired.
     *
     * @param  string  $vehicleId
     * @return int|null   null when no expiry date is recorded
     */
    public function daysUntilInsuranceExpiry(string $vehicleId): ?int
    {
        $vehicle = Vehicle::find($vehicleId);

        if (! $vehicle || ! $vehicle->insurance_expiry) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays(
            Carbon::parse($vehicle->insurance_expiry)->startOfDay(),
            absolute: false
        );
    }

    /**
     * Returns the alert level for a vehicle's insurance.
     *
     * @param  string  $vehicleId
     * @return string  'ok' | 'warning' | 'critical' | 'expired'
     */
    public function insuranceAlertLevel(string $vehicleId): string
    {
        $days = $this->daysUntilInsuranceExpiry($vehicleId);

        if ($days === null) {
            return 'ok';
        }

        if ($days < 0) {
            return 'expired';
        }

        if ($days <= self::CRITICAL_DAYS) {
            return 'critical';
        }

        if ($days <= self::WARNING_DAYS) {
            return 'warning';
        }

        return 'ok';
    }

    // -----------------------------------------------------------------------
    // Driver license / medical clearance checks
    // -----------------------------------------------------------------------

    /**
     * Returns the number of days until the driver's license expires.
     */
    public function daysUntilLicenseExpiry(string $driverId): ?int
    {
        $driver = Driver::find($driverId);

        if (! $driver || ! $driver->license_expiry) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays(
            Carbon::parse($driver->license_expiry)->startOfDay(),
            absolute: false
        );
    }

    /**
     * Returns the number of days until the driver's medical clearance expires.
     */
    public function daysUntilMedicalExpiry(string $driverId): ?int
    {
        $driver = Driver::find($driverId);

        if (! $driver || ! $driver->medical_clearance_expiry) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays(
            Carbon::parse($driver->medical_clearance_expiry)->startOfDay(),
            absolute: false
        );
    }

    // -----------------------------------------------------------------------
    // Fleet-wide scan (used by scheduled console commands)
    // -----------------------------------------------------------------------

    /**
     * Returns all vehicles with insurance expiring within $days days.
     *
     * @param  int  $days
     * @return \Illuminate\Support\Collection<Vehicle>
     */
    public function getExpiringInsuranceVehicles(int $days = self::WARNING_DAYS): Collection
    {
        $cutoff = now()->addDays($days)->endOfDay();

        return Vehicle::whereNotNull('insurance_expiry')
            ->where('insurance_expiry', '<=', $cutoff)
            ->where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
            ->orderBy('insurance_expiry')
            ->get();
    }

    /**
     * Returns all drivers with license expiring within $days days.
     *
     * @param  int  $days
     * @return \Illuminate\Support\Collection<Driver>
     */
    public function getExpiringLicenseDrivers(int $days = self::WARNING_DAYS): Collection
    {
        $cutoff = now()->addDays($days)->endOfDay();

        return Driver::whereNotNull('license_expiry')
            ->where('license_expiry', '<=', $cutoff)
            ->where('status', Driver::STATUS_ACTIVE)
            ->orderBy('license_expiry')
            ->get();
    }

    /**
     * Returns all drivers with medical clearance expiring within $days days.
     *
     * @param  int  $days
     * @return \Illuminate\Support\Collection<Driver>
     */
    public function getExpiringMedicalDrivers(int $days = self::WARNING_DAYS): Collection
    {
        $cutoff = now()->addDays($days)->endOfDay();

        return Driver::whereNotNull('medical_clearance_expiry')
            ->where('medical_clearance_expiry', '<=', $cutoff)
            ->where('status', Driver::STATUS_ACTIVE)
            ->orderBy('medical_clearance_expiry')
            ->get();
    }
}

