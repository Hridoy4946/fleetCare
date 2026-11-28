<?php

namespace App\Services;

use App\Models\FuelLog;
use App\Models\TollExpense;
use App\Models\Trip;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use MongoDB\BSON\UTCDateTime;

/**
 * TripCostService — Feature 8: trip operating-cost allocation.
 *
 * Rolls the fuel ledger (fuel_logs.cost) and the toll/parking ledger
 * (toll_expenses.amount) up into trips.cost_components. Only that sub-document
 * is written; status, timeline and every other trip field are left untouched.
 *
 * cost_components after a roll-up:
 *   fuel_cost        sum of fuel_logs.cost for the trip
 *   toll_cost        sum of toll_expenses.amount, type = toll
 *   parking_cost     sum of toll_expenses.amount, type = parking
 *   total_trip_cost  fuel_cost + toll_cost + parking_cost
 *   misc_cost        preserved as entered by the trip owner (Member 2)
 *   total            total_trip_cost + misc_cost, still read by Trip::totalCost()
 *   recalculated_at  when this roll-up ran
 *
 * The roll-up is idempotent: it always recomputes from the ledgers, so running
 * it again repairs any figure that drifted.
 */
class TripCostService
{
    /** Drivers can allocate expenses to trips completed within this many days. */
    public const DRIVER_RECENT_DAYS = 7;

    /** Trips completed within this many days are offered in the manager's form. */
    public const MANAGER_RECENT_DAYS = 30;

    /** Trip statuses that can receive expenses. */
    public const ALLOCATABLE_STATUSES = [Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED];

    /**
     * Recompute and store a trip's operating cost from the ledgers.
     *
     * @return array<string, mixed>|null  the stored cost_components, or null when the trip does not exist
     */
    public function recalculateTripOperatingCost(?string $tripId): ?array
    {
        if ($tripId === null || ! preg_match('/^[a-f0-9]{24}$/i', $tripId)) {
            return null;
        }

        try {
            // Serialise roll-ups per trip so a slower, older roll-up cannot
            // overwrite a newer one. Ledger writes happen before the lock, so
            // whichever roll-up runs last sees every expense.
            return Cache::lock('fleet:trip-cost:'.$tripId, 10)->block(5, fn () => $this->rollUp($tripId));
        } catch (LockTimeoutException) {
            // The expense itself is saved; the next roll-up for this trip repairs the totals.
            Log::warning('Trip cost roll-up skipped: lock busy', ['trip_id' => $tripId]);

            return null;
        }
    }

    private function rollUp(string $tripId): ?array
    {
        $trip = Trip::withTrashed()->find($tripId, ['_id', 'cost_components']);

        if ($trip === null) {
            return null;
        }

        $fuel    = (float) FuelLog::query()->where('trip_id', $tripId)->sum('cost');
        $toll    = (float) TollExpense::query()->where('trip_id', $tripId)->ofType(TollExpense::TYPE_TOLL)->sum('amount');
        $parking = (float) TollExpense::query()->where('trip_id', $tripId)->ofType(TollExpense::TYPE_PARKING)->sum('amount');

        $existing  = $this->namedKeys($trip->cost_components);
        $misc      = round((float) ($existing['misc_cost'] ?? 0), 2);
        $operating = round($fuel + $toll + $parking, 2);

        $components = array_merge($existing, [
            'fuel_cost'       => round($fuel, 2),
            'toll_cost'       => round($toll, 2),
            'parking_cost'    => round($parking, 2),
            'misc_cost'       => $misc,
            'total_trip_cost' => $operating,
            'total'           => round($operating + $misc, 2),
            'recalculated_at' => new UTCDateTime(now()),
        ]);

        DB::connection('mongodb')
            ->table('trips')
            ->where('_id', $tripId)
            ->update(['$set' => ['cost_components' => $components]]);

        return $components;
    }

    // -----------------------------------------------------------------------
    // Trip eligibility
    // -----------------------------------------------------------------------

    /**
     * Trips offered in the expense form: in progress, or completed recently.
     * Pass a driver id to restrict to that driver's trips.
     *
     * @return Collection<int, Trip>
     */
    public function allocatableTrips(?string $driverId = null): Collection
    {
        $recentDays = $driverId === null ? self::MANAGER_RECENT_DAYS : self::DRIVER_RECENT_DAYS;

        $query = Trip::query()
            ->where(function ($q) use ($recentDays) {
                $q->where('status', Trip::STATUS_IN_PROGRESS)
                    ->orWhere(function ($q) use ($recentDays) {
                        $q->where('status', Trip::STATUS_COMPLETED)
                            ->where('actual_end_time', '>=', now()->subDays($recentDays)->startOfDay());
                    });
            });

        if ($driverId !== null) {
            $query->where('driver_id', $driverId);
        }

        // In-progress trips first, then the most recently finished.
        return $query->get()
            ->sortBy(function (Trip $trip) {
                $latest = $trip->actual_end_time ?? $trip->actual_start_time ?? $trip->scheduled_time;

                return [$trip->status === Trip::STATUS_IN_PROGRESS ? 0 : 1, -($latest?->getTimestamp() ?? 0)];
            })
            ->values();
    }

    /**
     * Why an expense cannot be allocated to this trip, or null when it can.
     * Drivers ($driverId set) are limited to their own trips completed within
     * DRIVER_RECENT_DAYS; managers may allocate to any in-progress or completed trip.
     */
    public function allocationError(Trip $trip, ?string $driverId = null): ?string
    {
        if (! in_array($trip->status, self::ALLOCATABLE_STATUSES, true)) {
            return "Expenses can only be added to trips that are in progress or completed (this one is {$trip->status}).";
        }

        if ($driverId === null) {
            return null;
        }

        if ((string) $trip->driver_id !== $driverId) {
            return 'You can only add expenses to your own trips.';
        }

        if ($trip->status === Trip::STATUS_COMPLETED
            && $trip->actual_end_time !== null
            && $trip->actual_end_time->lt(now()->subDays(self::DRIVER_RECENT_DAYS)->startOfDay())) {
            return 'This trip finished more than '.self::DRIVER_RECENT_DAYS.' days ago. Ask a fleet manager to add the expense.';
        }

        return null;
    }

    // -----------------------------------------------------------------------
    // Reading cost breakdowns
    // -----------------------------------------------------------------------

    /**
     * Stored cost breakdowns for several trips.
     *
     * @param  list<string>  $tripIds
     * @return array<string, array{trip: Trip, fuel_cost: float, toll_cost: float, parking_cost: float, misc_cost: float, total_trip_cost: float, recalculated: bool}>
     */
    public function breakdowns(array $tripIds): array
    {
        if ($tripIds === []) {
            return [];
        }

        $result = [];

        foreach (Trip::withTrashed()->whereIn('_id', array_values(array_unique($tripIds)))->get() as $trip) {
            $components = $this->namedKeys($trip->cost_components);

            $fuel    = (float) ($components['fuel_cost'] ?? 0);
            $toll    = (float) ($components['toll_cost'] ?? 0);
            $parking = (float) ($components['parking_cost'] ?? 0);

            $result[(string) $trip->getKey()] = [
                'trip'            => $trip,
                'fuel_cost'       => $fuel,
                'toll_cost'       => $toll,
                'parking_cost'    => $parking,
                'misc_cost'       => (float) ($components['misc_cost'] ?? 0),
                'total_trip_cost' => (float) ($components['total_trip_cost'] ?? ($fuel + $toll + $parking)),
                'recalculated'    => isset($components['recalculated_at']),
            ];
        }

        return $result;
    }

    /**
     * cost_components as an array with string keys only. Trips created
     * without costs store an empty list ([]), and drivers may return nested
     * documents as objects, so both are normalised here.
     */
    private function namedKeys(mixed $components): array
    {
        if (is_object($components)) {
            $components = method_exists($components, 'getArrayCopy') ? $components->getArrayCopy() : get_object_vars($components);
        }

        if (! is_array($components)) {
            return [];
        }

        return array_filter($components, 'is_string', ARRAY_FILTER_USE_KEY);
    }
}
