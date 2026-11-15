<?php

namespace App\Services;

use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;

class FuelEfficiencyService
{
    public function fleetEfficiencySummary(?Carbon $from = null, ?Carbon $to = null): Collection
    {
        $vehicles = Vehicle::all();

        return $vehicles->map(function (Vehicle $vehicle) use ($from, $to) {
            $id = (string) $vehicle->getKey();

            $fuelQuery = FuelLog::where('vehicle_id', $id);
            if ($from) $fuelQuery->where('filled_at', '>=', $from->copy()->startOfDay());
            if ($to)   $fuelQuery->where('filled_at', '<=', $to->copy()->endOfDay());

            $logs          = $fuelQuery->get();
            $totalLitres   = (float) $logs->sum('litres_filled');
            $totalFuelCost = (float) $logs->sum('total_cost');

            $tripQuery = Trip::where('vehicle_id', $id)->where('status', Trip::STATUS_COMPLETED);
            if ($from) $tripQuery->where('actual_end_time', '>=', $from->copy()->startOfDay());
            if ($to)   $tripQuery->where('actual_end_time', '<=', $to->copy()->endOfDay());

            $trips   = $tripQuery->whereNotNull('start_odometer_km')->whereNotNull('end_odometer_km')->get();
            $totalKm = $trips->sum(fn (Trip $t) => max(0, $t->end_odometer_km - $t->start_odometer_km));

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
}

