<?php

namespace App\Services;

use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * FuelEfficiencyService — Feature 7: fuel consumption ledger and anomaly detection.
 *
 * Efficiency uses the full-tank method: litres added at a fill cover the
 * distance driven since the vehicle's previous fill. Each new fill is compared
 * with the moving average of the vehicle's previous N fills
 * (config motiur.fuel_moving_average_window). It is flagged as an anomaly when
 * it deviates by more than config motiur.fuel_anomaly_tolerance_percent in
 * either direction.
 *
 * The fleet reporting methods at the bottom (averageKmPerLitre, costPerKm,
 * fleetEfficiencySummary) keep the signatures AnalyticsController relies on.
 */
class FuelEfficiencyService
{
    /** Seconds to wait for another fill of the same vehicle to finish saving. */
    private const LOCK_WAIT_SECONDS = 5;

    // -----------------------------------------------------------------------
    // Recording
    // -----------------------------------------------------------------------

    /**
     * Validate the odometer sequence, compute efficiency metrics and store a fill.
     *
     * Expects validated input: vehicle_id, driver_id, liters, cost, odometer,
     * and optionally trip_id, logged_at, fuel_station, receipt_reference,
     * notes, recorded_by.
     *
     * @throws ValidationException when the odometer or timestamp does not move
     *                             forward from the vehicle's previous fill
     */
    public function recordFuelLog(array $data): FuelLog
    {
        $vehicleId = (string) $data['vehicle_id'];

        try {
            // Serialise fills per vehicle so two submissions cannot both pass
            // the "odometer must increase" check against the same previous fill.
            return Cache::lock('fleet:fuel-log:'.$vehicleId, 10)
                ->block(self::LOCK_WAIT_SECONDS, fn () => $this->storeFill($vehicleId, $data));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'odometer' => 'Another fuel log for this vehicle is being saved. Please submit again.',
            ]);
        }
    }

    private function storeFill(string $vehicleId, array $data): FuelLog
    {
        $loggedAt = isset($data['logged_at']) ? Carbon::parse($data['logged_at']) : now();
        $odometer = (float) $data['odometer'];
        $liters   = (float) $data['liters'];
        $previous = $this->latestFill($vehicleId);

        if ($previous !== null && $odometer <= $previous->odometer) {
            throw ValidationException::withMessages([
                'odometer' => sprintf(
                    'Odometer must be greater than the previous reading of %s km (logged %s).',
                    number_format($previous->odometer, 1),
                    $previous->logged_at?->format('d M Y, H:i') ?? 'earlier',
                ),
            ]);
        }

        if ($previous?->logged_at !== null && $loggedAt->lt($previous->logged_at)) {
            throw ValidationException::withMessages([
                'logged_at' => 'This fill cannot be dated before the vehicle\'s previous fill ('
                    .$previous->logged_at->format('d M Y, H:i').').',
            ]);
        }

        $metrics = $this->evaluate(
            $previous?->odometer,
            $odometer,
            $liters,
            $this->recentEfficiencies($vehicleId),
        );

        return FuelLog::create([
            'vehicle_id'        => $vehicleId,
            'driver_id'         => (string) $data['driver_id'],
            'trip_id'           => $data['trip_id'] ?? null,
            'liters'            => round($liters, 2),
            'cost'              => round((float) $data['cost'], 2),
            'odometer'          => round($odometer, 1),
            'logged_at'         => $loggedAt,
            'audited_at'        => now(),
            'recorded_by'       => $data['recorded_by'] ?? null,
            'fuel_station'      => $data['fuel_station'] ?? null,
            'receipt_reference' => $data['receipt_reference'] ?? null,
            'notes'             => $data['notes'] ?? null,
        ] + $metrics);
    }

    // -----------------------------------------------------------------------
    // Anomaly evaluation
    // -----------------------------------------------------------------------

    /**
     * Compute the efficiency fields for one fill.
     *
     * @param  float|null   $previousOdometer  null when this is the vehicle's first fill
     * @param  list<float>  $baseline          km/L of earlier fills (at most the window size)
     * @return array<string, mixed>            FuelLog attributes
     */
    public function evaluate(?float $previousOdometer, float $odometer, float $liters, array $baseline): array
    {
        $tolerance = $this->tolerancePercent();

        $metrics = [
            'prev_odometer'         => $previousOdometer,
            'distance_delta'        => null,
            'efficiency_km_per_l'   => null,
            'moving_avg_efficiency' => null,
            'deviation_percent'     => null,
            'is_anomaly'            => false,
            'anomaly_reason'        => null,
            'tolerance_used'        => $tolerance,
        ];

        // First fill for this vehicle: nothing to compare against.
        if ($previousOdometer === null) {
            return $metrics;
        }

        // Only reachable when auditing imported or legacy data;
        // recordFuelLog() rejects these before they are stored.
        if ($liters <= 0) {
            return ['is_anomaly' => true, 'anomaly_reason' => 'No litres recorded for this fill.'] + $metrics;
        }

        if ($odometer <= $previousOdometer) {
            return ['is_anomaly' => true, 'anomaly_reason' => 'Odometer did not increase since the previous fill.'] + $metrics;
        }

        $distance   = $odometer - $previousOdometer;
        $efficiency = $distance / $liters;

        $metrics['distance_delta']      = round($distance, 1);
        $metrics['efficiency_km_per_l'] = round($efficiency, 2);

        if ($baseline === []) {
            return $metrics; // second fill: first efficiency figure, no average yet
        }

        $average = array_sum($baseline) / count($baseline);

        if ($average <= 0) {
            return $metrics;
        }

        $deviation = abs($efficiency - $average) / $average * 100;

        $metrics['moving_avg_efficiency'] = round($average, 2);
        $metrics['deviation_percent']     = round($deviation, 1);

        if ($deviation > $tolerance) {
            $metrics['is_anomaly']     = true;
            $metrics['anomaly_reason'] = sprintf(
                '%.2f km/L is %.1f%% %s the %.2f km/L average of the last %d %s.',
                $efficiency,
                $deviation,
                $efficiency < $average ? 'below' : 'above',
                $average,
                count($baseline),
                count($baseline) === 1 ? 'fill' : 'fills',
            );
        }

        return $metrics;
    }

    /**
     * Recompute metrics for a vehicle's logs in chronological order.
     *
     * Without $force only logs that were never audited (imported, legacy or
     * seeded documents) are updated; already-audited logs still feed the
     * moving average. With $force every log is recomputed, which is needed
     * after changing the tolerance or window settings.
     *
     * @return array{audited: int, anomalies: int, newly_flagged: list<FuelLog>}
     */
    public function auditVehicle(string $vehicleId, bool $force = false, bool $dryRun = false): array
    {
        $window = $this->window();

        $logs = FuelLog::query()
            ->where('vehicle_id', $vehicleId)
            ->get()
            ->each(fn (FuelLog $log) => $log->normalizeLegacyAttributes())
            ->sortBy(fn (FuelLog $log) => [$log->logged_at?->getTimestamp() ?? 0, (float) $log->odometer])
            ->values();

        $previous     = null;
        $efficiencies = [];
        $audited      = 0;
        $anomalies    = 0;
        $newlyFlagged = [];

        foreach ($logs as $log) {
            if ($force || $log->audited_at === null) {
                $wasAnomaly = (bool) $log->is_anomaly;

                $log->fill($this->evaluate(
                    $previous?->odometer,
                    (float) $log->odometer,
                    (float) $log->liters,
                    array_slice($efficiencies, -$window),
                ));
                $log->audited_at = now();

                if (! $dryRun) {
                    $log->save();
                }

                $audited++;

                if ($log->is_anomaly && ! $wasAnomaly) {
                    $newlyFlagged[] = $log;
                }
            }

            if ($log->is_anomaly) {
                $anomalies++;
            }

            if ($log->efficiency_km_per_l !== null) {
                $efficiencies[] = (float) $log->efficiency_km_per_l;
            }

            // A reading that went backwards stays flagged and does not become
            // the reference point for the next fill.
            if ($log->odometer !== null && ($previous === null || $log->odometer > $previous->odometer)) {
                $previous = $log;
            }
        }

        return ['audited' => $audited, 'anomalies' => $anomalies, 'newly_flagged' => $newlyFlagged];
    }

    // -----------------------------------------------------------------------
    // Ledger queries
    // -----------------------------------------------------------------------

    /** Most recent fill with an odometer reading for a vehicle. */
    public function latestFill(string $vehicleId): ?FuelLog
    {
        return FuelLog::query()
            ->where('vehicle_id', $vehicleId)
            ->whereNotNull('odometer')
            ->orderByDesc('logged_at')
            ->orderByDesc('odometer')
            ->first();
    }

    /**
     * km/L of the vehicle's most recent fills, oldest first.
     *
     * @return list<float>
     */
    public function recentEfficiencies(string $vehicleId): array
    {
        return FuelLog::query()
            ->where('vehicle_id', $vehicleId)
            ->whereNotNull('efficiency_km_per_l')
            ->orderByDesc('logged_at')
            ->limit($this->window())
            ->get(['efficiency_km_per_l'])
            ->map(fn (FuelLog $log) => (float) $log->efficiency_km_per_l)
            ->reverse()
            ->values()
            ->all();
    }

    /**
     * Highest odometer reading per vehicle, used by the entry form to show
     * the minimum acceptable reading.
     *
     * @return array<string, float> vehicle_id => km
     */
    public function lastOdometers(): array
    {
        $rows = DB::connection('mongodb')->getCollection('fuel_logs')->aggregate([
            ['$match' => ['odometer' => ['$ne' => null]]],
            ['$group' => ['_id' => '$vehicle_id', 'odometer' => ['$max' => '$odometer']]],
        ], ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]);

        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row['_id']] = (float) $row['odometer'];
        }

        return $result;
    }

    /**
     * Per-vehicle efficiency figures for the manager dashboard.
     *
     * @return array<string, array{fills: int, avg_efficiency: ?float, latest_efficiency: ?float, anomalies: int, total_liters: float, total_cost: float}>
     *         keyed by vehicle_id
     */
    public function vehicleEfficiencySummary(): array
    {
        $rows = DB::connection('mongodb')->getCollection('fuel_logs')->aggregate([
            ['$match' => ['liters' => ['$ne' => null]]],
            ['$sort' => ['logged_at' => -1]],
            ['$group' => [
                '_id'               => '$vehicle_id',
                'fills'             => ['$sum' => 1],
                'avg_efficiency'    => ['$avg' => '$efficiency_km_per_l'],
                'latest_efficiency' => ['$first' => '$efficiency_km_per_l'],
                'anomalies'         => ['$sum' => ['$cond' => [['$eq' => ['$is_anomaly', true]], 1, 0]]],
                'total_liters'      => ['$sum' => '$liters'],
                'total_cost'        => ['$sum' => '$cost'],
            ]],
        ], ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]);

        $summary = [];

        foreach ($rows as $row) {
            $summary[(string) $row['_id']] = [
                'fills'             => (int) $row['fills'],
                'avg_efficiency'    => $row['avg_efficiency'] === null ? null : round((float) $row['avg_efficiency'], 2),
                'latest_efficiency' => $row['latest_efficiency'] === null ? null : round((float) $row['latest_efficiency'], 2),
                'anomalies'         => (int) $row['anomalies'],
                'total_liters'      => round((float) $row['total_liters'], 2),
                'total_cost'        => round((float) $row['total_cost'], 2),
            ];
        }

        return $summary;
    }

    public function tolerancePercent(): float
    {
        return (float) config('motiur.fuel_anomaly_tolerance_percent', 20.0);
    }

    public function window(): int
    {
        return max(1, (int) config('motiur.fuel_moving_average_window', 5));
    }

    // -----------------------------------------------------------------------
    // Fleet reporting (used by AnalyticsController)
    // -----------------------------------------------------------------------

    /**
     * Average km/L for a vehicle within an optional date range, from the
     * odometer span across fills.
     *
     * @return float|null null when fewer than two fills
     */
    public function averageKmPerLitre(string $vehicleId, ?Carbon $from = null, ?Carbon $to = null): ?float
    {
        $logs = $this->fillsBetween($vehicleId, $from, $to)
            ->whereNotNull('odometer')
            ->orderBy('logged_at')
            ->get();

        if ($logs->count() < 2) {
            return null;
        }

        $distanceKm = $logs->last()->odometer - $logs->first()->odometer;

        // The first fill's litres covered driving before the period started.
        $litresConsumed = $logs->skip(1)->sum('liters');

        if ($litresConsumed <= 0 || $distanceKm <= 0) {
            return null;
        }

        return round($distanceKm / $litresConsumed, 2);
    }

    /**
     * Fuel cost per kilometre for a vehicle: fuel spend divided by the
     * distance of completed trips in the same period.
     */
    public function costPerKm(string $vehicleId, ?Carbon $from = null, ?Carbon $to = null): ?float
    {
        $fuelCost = (float) $this->fillsBetween($vehicleId, $from, $to)->sum('cost');
        $totalKm  = $this->completedTripKm($vehicleId, $from, $to);

        if ($totalKm <= 0 || $fuelCost <= 0) {
            return null;
        }

        return round($fuelCost / $totalKm, 4);
    }

    /**
     * Fleet-wide efficiency summary, one row per non-retired vehicle.
     *
     * @return Collection<int, array{vehicle: Vehicle, km_per_litre: ?float, cost_per_km: ?float, total_km: float, total_litres: float, total_fuel_cost: float}>
     */
    public function fleetEfficiencySummary(?Carbon $from = null, ?Carbon $to = null): Collection
    {
        $vehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->get();

        return $vehicles->map(function (Vehicle $vehicle) use ($from, $to) {
            $id = (string) $vehicle->getKey();

            $logs          = $this->fillsBetween($id, $from, $to)->get(['liters', 'cost']);
            $totalLitres   = (float) $logs->sum('liters');
            $totalFuelCost = (float) $logs->sum('cost');
            $totalKm       = $this->completedTripKm($id, $from, $to);

            return [
                'vehicle'         => $vehicle,
                'km_per_litre'    => ($totalLitres > 0 && $totalKm > 0) ? round($totalKm / $totalLitres, 2) : null,
                'cost_per_km'     => ($totalKm > 0 && $totalFuelCost > 0) ? round($totalFuelCost / $totalKm, 4) : null,
                'total_km'        => round($totalKm, 1),
                'total_litres'    => round($totalLitres, 2),
                'total_fuel_cost' => round($totalFuelCost, 2),
            ];
        });
    }

    private function fillsBetween(string $vehicleId, ?Carbon $from, ?Carbon $to): \Illuminate\Database\Eloquent\Builder
    {
        $query = FuelLog::query()->where('vehicle_id', $vehicleId);

        if ($from) {
            $query->where('logged_at', '>=', $from->copy()->startOfDay());
        }

        if ($to) {
            $query->where('logged_at', '<=', $to->copy()->endOfDay());
        }

        return $query;
    }

    private function completedTripKm(string $vehicleId, ?Carbon $from, ?Carbon $to): float
    {
        $query = Trip::where('vehicle_id', $vehicleId)
            ->where('status', Trip::STATUS_COMPLETED)
            ->whereNotNull('start_odometer_km')
            ->whereNotNull('end_odometer_km');

        if ($from) {
            $query->where('actual_end_time', '>=', $from->copy()->startOfDay());
        }

        if ($to) {
            $query->where('actual_end_time', '<=', $to->copy()->endOfDay());
        }

        return (float) $query->get()->sum(fn (Trip $trip) => $trip->end_odometer_km - $trip->start_odometer_km);
    }
}
