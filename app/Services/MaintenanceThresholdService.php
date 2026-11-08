<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MaintenanceAlert;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Feature 11: mileage AND time service checks, 90% warning, grace-period dispatch hold. */
class MaintenanceThresholdService
{
    public const MAX_CONCURRENT_WORK_ORDERS = 2;

    /** Pure assessment of one vehicle; no database writes. */
    public function assess(Vehicle $vehicle): array
    {
        $issues = [];
        if ($vehicle->next_service_km !== null && (float) $vehicle->next_service_km > 0) {
            $target = (float) $vehicle->next_service_km;
            $current = (float) $vehicle->odometer_km;
            $start = $vehicle->last_service_km !== null
                ? (float) $vehicle->last_service_km
                : max(0, $target - (float) ($vehicle->service_interval_km ?: config('fleetcare.service_interval_km')));
            $warningAt = $start + .9 * max(0, $target - $start);
            $grace = (float) config('fleetcare.maintenance_grace_km');
            $severity = $current > $target + $grace ? 'blocked' : ($current >= $target ? 'due' : ($current >= $warningAt ? 'warning' : null));
            if ($severity !== null) {
                $issues[] = [
                    'rule_key' => 'mileage:'.$target, 'severity' => $severity,
                    'message' => "Mileage service {$severity}: {$current} km; target {$target} km (grace {$grace} km).",
                    'threshold_km' => $target, 'odometer_km' => $current, 'due_date' => null,
                ];
            }
        }

        if ($vehicle->next_service_date) {
            $due = Carbon::parse($vehicle->next_service_date)->startOfDay();
            $today = now()->startOfDay();
            $graceDays = (int) config('fleetcare.maintenance_grace_days');
            $warningDays = (int) config('fleetcare.maintenance_warning_days');
            $severity = $today->gt($due->copy()->addDays($graceDays)) ? 'blocked'
                : ($today->gte($due) ? 'due' : ($today->gte($due->copy()->subDays($warningDays)) ? 'warning' : null));
            if ($severity !== null) {
                $issues[] = [
                    'rule_key' => 'date:'.$due->toDateString(), 'severity' => $severity,
                    'message' => "Calendar service {$severity}: due {$due->toDateString()} (grace {$graceDays} days).",
                    'threshold_km' => null, 'odometer_km' => (float) $vehicle->odometer_km, 'due_date' => $due,
                ];
            }
        }
        return $issues;
    }

    public function shouldBlockDispatch(Vehicle $vehicle): bool
    {
        return collect($this->assess($vehicle))->contains(fn ($issue) => $issue['severity'] === 'blocked');
    }

    public function checkMileageThreshold(string $vehicleId): bool
    {
        $v = Vehicle::find($vehicleId);
        return $v !== null && $v->next_service_km !== null && (float) $v->odometer_km >= (float) $v->next_service_km;
    }

    public function isApproachingThreshold(string $vehicleId): bool
    {
        $v = Vehicle::find($vehicleId);
        return $v !== null && collect($this->assess($v))->contains(fn ($i) => str_starts_with($i['rule_key'], 'mileage:') && $i['severity'] === 'warning');
    }

    public function getOverdueVehicles(): Collection
    {
        return Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->get()
            ->filter(fn (Vehicle $v) => collect($this->assess($v))->contains(fn ($i) => in_array($i['severity'], ['due', 'blocked'], true)));
    }

    public function getApproachingVehicles(): Collection
    {
        return Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->get()
            ->filter(fn (Vehicle $v) => collect($this->assess($v))->contains(fn ($i) => $i['severity'] === 'warning'));
    }

    public function isOverCommitted(string $vehicleId): bool
    {
        return WorkOrder::where('vehicle_id', $vehicleId)
            ->whereIn('status', [WorkOrder::STATUS_ASSIGNED, WorkOrder::STATUS_APPROVED, WorkOrder::STATUS_IN_PROGRESS])->count()
            >= self::MAX_CONCURRENT_WORK_ORDERS;
    }

    /** Idempotent scan: one alert per (vehicle, threshold), and obsolete alerts are resolved. */
    public function scanVehicle(Vehicle $vehicle): int
    {
        $vehicleId = (string) $vehicle->getKey();
        $issues = $this->assess($vehicle);
        $keys = array_column($issues, 'rule_key');
        $open = MaintenanceAlert::where('vehicle_id', $vehicleId)->where('status', 'Open')->get();
        foreach ($open as $alert) {
            if (! in_array($alert->rule_key, $keys, true)) {
                $alert->update(['status' => 'Resolved', 'resolved_at' => now()]);
            }
        }
        foreach ($issues as $issue) {
            $alert = MaintenanceAlert::firstOrCreate(
                ['vehicle_id' => $vehicleId, 'rule_key' => $issue['rule_key']],
                $issue + ['status' => 'Open', 'triggered_at' => now()]
            );
            if ($alert->status !== 'Open' || $alert->severity !== $issue['severity']) {
                $alert->update($issue + ['status' => 'Open', 'resolved_at' => null]);
            }
        }
        return count($issues);
    }

    public function scanFleet(): array
    {
        $vehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->get();
        $issues = 0;
        foreach ($vehicles as $vehicle) {
            $issues += $this->scanVehicle($vehicle);
        }
        return ['vehicles_scanned' => $vehicles->count(), 'alerts_active' => $issues];
    }

    /** Called on preventive completion, within the work order transaction. */
    public function advanceServiceThreshold(string $vehicleId, ?float $serviceIntervalKm = null): void
    {
        $vehicle = Vehicle::findOrFail($vehicleId);
        $before = $vehicle->only(['last_service_km', 'next_service_km', 'last_service_date', 'next_service_date']);
        $interval = $serviceIntervalKm ?? (float) ($vehicle->service_interval_km ?: config('fleetcare.service_interval_km'));
        $vehicle->last_service_km = (float) $vehicle->odometer_km;
        $vehicle->next_service_km = (float) $vehicle->odometer_km + $interval;
        $vehicle->last_service_date = now();
        if ($vehicle->service_interval_days) {
            $vehicle->next_service_date = now()->addDays((int) $vehicle->service_interval_days);
        }
        $vehicle->save();
        MaintenanceAlert::where('vehicle_id', $vehicleId)->where('status', 'Open')->update(['status' => 'Resolved', 'resolved_at' => now()]);
        AuditLog::record('vehicle.service_threshold_advanced', 'Vehicle', $vehicleId, $before,
            $vehicle->only(['last_service_km', 'next_service_km', 'last_service_date', 'next_service_date']));
    }
}
