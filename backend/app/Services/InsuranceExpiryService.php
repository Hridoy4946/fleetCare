<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class InsuranceExpiryService
{
    public const WARNING_DAYS = 30;
    public const CRITICAL_DAYS = 7;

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

    public function getExpiringInsuranceVehicles(int $days = self::WARNING_DAYS): Collection
    {
        $cutoff = now()->addDays($days)->endOfDay();

        return Vehicle::whereNotNull('insurance_expiry')
            ->where('insurance_expiry', '<=', $cutoff)
            ->where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
            ->orderBy('insurance_expiry')
            ->get();
    }

    public function getExpiringLicenseDrivers(int $days = self::WARNING_DAYS): Collection
    {
        $cutoff = now()->addDays($days)->endOfDay();

        return Driver::whereNotNull('license_expiry')
            ->where('license_expiry', '<=', $cutoff)
            ->where('status', Driver::STATUS_ACTIVE)
            ->orderBy('license_expiry')
            ->get();
    }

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

