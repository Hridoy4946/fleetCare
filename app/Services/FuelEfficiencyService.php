<?php

namespace App\Services;

use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;

/**
 * FuelEfficiencyService
 *
 * Calculates fuel consumption metrics at the vehicle, driver, and fleet levels.
 * All calculations are based on FuelLog + completed Trip documents stored in
 * MongoDB.
 */
class FuelEfficiencyService
{
    // -----------------------------------------------------------------------
    // Vehicle-level metrics
    // -----------------------------------------------------------------------

    /**
     * Calculate average fuel efficiency (km per litre) for a vehicle
     * within an optional date range.
     *
     * @param  string            $vehicleId
     * @param  Carbon|null       $from      Start date (inclusive)
     * @param  Carbon|null       $to        End date (inclusive)
     * @return float|null        km/l — null when insufficient data
     */
    public function averageKmPerLitre(
        string $vehicleId,
        ?Carbon $from = null,
        ?Carbon $to   = null
    ): ?float {
        $query = FuelLog::where('vehicle_id', $vehicleId);

        if ($from) {
            $query->where('filled_at', '>=', $from->startOfDay());
        }
        if ($to) {
            $query->where('filled_at', '<=', $to->endOfDay());
        }

        $logs = $query->orderBy('filled_at')->get();

        if ($logs->count() < 2) {
            return null; // need at least two fill-ups to calculate
        }

        // Distance = last odometer − first odometer over the period
        $distanceKm = $logs->last()->odometer_km - $logs->first()->odometer_km;

        // Exclude the first fill-up from fuel sum (it was used to cover previous period)
        $litresConsumed = $logs->skip(1)->sum('litres_filled');

        if ($litresConsumed <= 0 || $distanceKm <= 0) {
            return null;
        }

        return round($distanceKm / $litresConsumed, 2);
    }

    /**
     * Calculate cost per kilometre for a vehicle based on fuel spend and
     * completed trips.
     *
     * @param  string            $vehicleId
     * @param  Carbon|null       $from
     * @param  Carbon|null       $to
     * @return float|null        BDT / km (or local currency unit)
     */
    public function costPerKm(
        string $vehicleId,
        ?Carbon $from = null,
        ?Carbon $to   = null
    ): ?float {
        // Fuel cost
        $fuelQuery = FuelLog::where('vehicle_id', $vehicleId);
        if ($from) $fuelQuery->where('filled_at', '>=', $from->startOfDay());
        if ($to)   $fuelQuery->where('filled_at', '<=', $to->endOfDay());
        $fuelCost = (float) $fuelQuery->sum('total_cost');

        // Distance from completed trips
        $tripQuery = Trip::where('vehicle_id', $vehicleId)
            ->where('status', Trip::STATUS_COMPLETED)
            ->whereNotNull('start_odometer_km')
            ->whereNotNull('end_odometer_km');

        if ($from) $tripQuery->where('actual_end_time', '>=', $from->startOfDay());
        if ($to)   $tripQuery->where('actual_end_time', '<=', $to->endOfDay());

        $trips      = $tripQuery->get();
        $totalKm    = $trips->sum(fn (Trip $t) => $t->end_odometer_km - $t->start_odometer_km);

        if ($totalKm <= 0 || $fuelCost <= 0) {
            return null;
        }

        return round($fuelCost / $totalKm, 4);
    }

    // -----------------------------------------------------------------------
    // Fleet-wide summary
    // -----------------------------------------------------------------------

    /**
     * Build a fleet-wide efficiency summary (one row per vehicle).
     *
     * Returns a Collection of arrays:
     *   [
     *     'vehicle'       => Vehicle,
     *     'km_per_litre'  => float|null,
     *     'cost_per_km'   => float|null,
     *     'total_km'      => float,
     *     'total_litres'  => float,
     *     'total_fuel_cost'=> float,
     *   ]
     *
     * @param  Carbon|null  $from
     * @param  Carbon|null  $to
     * @return \Illuminate\Support\Collection
     */
    public function fleetEfficiencySummary(?Carbon $from = null, ?Carbon $to = null): Collection
    {
        $vehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->get();

        return $vehicles->map(function (Vehicle $vehicle) use ($from, $to) {
            $id = (string) $vehicle->getKey();

            $fuelQuery = FuelLog::where('vehicle_id', $id);
            if ($from) $fuelQuery->where('filled_at', '>=', $from->startOfDay());
            if ($to)   $fuelQuery->where('filled_at', '<=', $to->endOfDay());

            $logs          = $fuelQuery->get();
            $totalLitres   = (float) $logs->sum('litres_filled');
            $totalFuelCost = (float) $logs->sum('total_cost');

            $tripQuery = Trip::where('vehicle_id', $id)->where('status', Trip::STATUS_COMPLETED);
            if ($from) $tripQuery->where('actual_end_time', '>=', $from->startOfDay());
            if ($to)   $tripQuery->where('actual_end_time', '<=', $to->endOfDay());

            $trips   = $tripQuery->whereNotNull('start_odometer_km')->whereNotNull('end_odometer_km')->get();
            $totalKm = $trips->sum(fn (Trip $t) => $t->end_odometer_km - $t->start_odometer_km);

            return [
                'vehicle'        => $vehicle,
                'km_per_litre'   => ($totalLitres > 0 && $totalKm > 0)
                    ? round($totalKm / $totalLitres, 2)
                    : null,
                'cost_per_km'    => ($totalKm > 0 && $totalFuelCost > 0)
                    ? round($totalFuelCost / $totalKm, 4)
                    : null,
                'total_km'       => round($totalKm, 1),
                'total_litres'   => round($totalLitres, 2),
                'total_fuel_cost'=> round($totalFuelCost, 2),
            ];
        });
    }
}

