<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\InsurancePolicy;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * InsuranceExpiryService
 *
 * Feature 15: Insurance Policy & Expiry Notification Pipeline
 *
 * Monitors insurance, fitness, and tax token expiry dates across the fleet and
 * surfaces alerts both programmatically (for controllers/dispatch) and via the
 * scheduled console job with per-window deduplication.
 */
class InsuranceExpiryService
{
    /**
     * Default days before expiry at which alerts are raised.
     *
     * @var array<int>
     */
    public const DEFAULT_THRESHOLDS = [30, 15, 7, 1];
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

    // -----------------------------------------------------------------------
    // Feature 15: Insurance Policy Pipeline & Deduplicated Notifications
    // -----------------------------------------------------------------------

    /**
     * Return configured reminder thresholds sorted ascending (e.g. [1, 7, 15, 30]).
     *
     * @return array<int>
     */
    public function alertThresholds(): array
    {
        $configured = config('fleetcare.insurance_alert_thresholds', self::DEFAULT_THRESHOLDS);
        $thresholds = array_values(array_unique(array_map('intval', is_array($configured) ? $configured : self::DEFAULT_THRESHOLDS)));
        sort($thresholds, SORT_NUMERIC);

        return $thresholds ?: [1, 7, 15, 30];
    }

    /**
     * Return active/expired InsurancePolicy records expiring within $days days (or already expired).
     *
     * @return \Illuminate\Support\Collection<InsurancePolicy>
     */
    public function getExpiringPolicies(int $days = 60): Collection
    {
        $cutoff = now()->addDays($days)->endOfDay();

        return InsurancePolicy::with('vehicle')
            ->whereIn('status', [InsurancePolicy::STATUS_ACTIVE, InsurancePolicy::STATUS_EXPIRED])
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', $cutoff)
            ->orderBy('expiry_date')
            ->get()
            ->filter(fn (InsurancePolicy $p) => optional($p->vehicle)->lifecycle_state !== Vehicle::LIFECYCLE_RETIRED)
            ->values();
    }

    /**
     * Check whether a vehicle has an expired Insurance Policy without a valid active replacement.
     */
    public function getBlockingExpiredInsurancePolicy(string $vehicleId): ?InsurancePolicy
    {
        $policies = InsurancePolicy::where('vehicle_id', $vehicleId)
            ->where('policy_type', InsurancePolicy::TYPE_INSURANCE)
            ->whereIn('status', [InsurancePolicy::STATUS_ACTIVE, InsurancePolicy::STATUS_EXPIRED])
            ->get();

        if ($policies->isEmpty()) {
            return null;
        }

        $hasValidActive = $policies->contains(function (InsurancePolicy $policy) {
            return $policy->status === InsurancePolicy::STATUS_ACTIVE && ! $policy->isExpired();
        });

        if ($hasValidActive) {
            return null;
        }

        return $policies->first(fn (InsurancePolicy $policy) => $policy->isExpired());
    }

    /**
     * Keep Vehicle.insurance_expiry synchronized with the latest active Insurance Policy.
     */
    public function syncVehicleInsuranceExpiry(Vehicle $vehicle): void
    {
        $latestPolicy = InsurancePolicy::where('vehicle_id', (string) $vehicle->getKey())
            ->where('policy_type', InsurancePolicy::TYPE_INSURANCE)
            ->whereIn('status', [InsurancePolicy::STATUS_ACTIVE, InsurancePolicy::STATUS_EXPIRED])
            ->orderByDesc('expiry_date')
            ->first();

        if ($latestPolicy && $latestPolicy->expiry_date) {
            $vehicle->insurance_expiry = $latestPolicy->expiry_date;
            $vehicle->save();
        }
    }

    /**
     * Determine the alert window key ('expired' or threshold days as string) for a remaining-days count.
     */
    public function resolveAlertWindow(?int $daysRemaining): ?string
    {
        if ($daysRemaining === null) {
            return null;
        }

        if ($daysRemaining < 0) {
            return 'expired';
        }

        foreach ($this->alertThresholds() as $threshold) {
            if ($daysRemaining <= $threshold) {
                return (string) $threshold;
            }
        }

        return null;
    }

    /**
     * Scan all active/expired policies, trigger deduplicated expiry alerts, and update expired statuses.
     *
     * @return array{scanned: int, alerts_sent: int, expired: int, skipped_duplicate: int, details: array<int, array<string, mixed>>}
     */
    public function scanAndNotify(bool $dryRun = false, ?\App\Models\User $actor = null): array
    {
        $policies = InsurancePolicy::with('vehicle')
            ->whereIn('status', [InsurancePolicy::STATUS_ACTIVE, InsurancePolicy::STATUS_EXPIRED])
            ->whereNotNull('expiry_date')
            ->orderBy('expiry_date')
            ->get();

        $summary = [
            'scanned'           => 0,
            'alerts_sent'       => 0,
            'expired'           => 0,
            'skipped_duplicate' => 0,
            'details'           => [],
        ];

        foreach ($policies as $policy) {
            if (optional($policy->vehicle)->lifecycle_state === Vehicle::LIFECYCLE_RETIRED) {
                continue;
            }

            $summary['scanned']++;
            $days = $policy->daysUntilExpiry();
            $window = $this->resolveAlertWindow($days);

            if ($window === null) {
                continue;
            }

            if ($window === 'expired') {
                $summary['expired']++;
            }

            $notifiedWindows = array_map('strval', $policy->notified_windows ?? []);
            if (in_array($window, $notifiedWindows, true)) {
                $summary['skipped_duplicate']++;
                continue;
            }

            $detail = [
                'policy_id'      => (string) $policy->getKey(),
                'policy_number'  => $policy->policy_number,
                'policy_type'    => $policy->policy_type,
                'vehicle_id'     => $policy->vehicle_id,
                'plate_number'   => optional($policy->vehicle)->plate_number,
                'days_remaining' => $days,
                'window'         => $window,
            ];

            if (! $dryRun) {
                $notifiedWindows[] = $window;
                $policy->notified_windows = array_values(array_unique($notifiedWindows));
                $policy->last_notified_at = now();

                if ($window === 'expired' && $policy->status === InsurancePolicy::STATUS_ACTIVE) {
                    $policy->status = InsurancePolicy::STATUS_EXPIRED;
                }

                $policy->save();

                AuditLog::record(
                    action:   $window === 'expired' ? 'insurance.expired_alert' : 'insurance.expiry_warning',
                    entity:   'InsurancePolicy',
                    entityId: (string) $policy->getKey(),
                    before:   null,
                    after:    $detail,
                    actor:    $actor
                );
            }

            $summary['alerts_sent']++;
            $summary['details'][] = $detail;
        }

        return $summary;
    }
}
