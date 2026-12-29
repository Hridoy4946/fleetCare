<?php

namespace App\Services;

use App\Models\FuelLog;
use App\Models\TollExpense;
use App\Models\Trip;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use MongoDB\BSON\Decimal128;
use MongoDB\BSON\ObjectId;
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
 *
 * Feature 17 adds fleetCostAnalytics() at the end of this class: fleet-wide
 * cost per kilometre by vehicle, department and month.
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

    // =======================================================================
    // Feature 17 — fleet cost-per-kilometre analytics
    // =======================================================================
    //
    // Reads six collections owned by other features through the mongodb
    // connection only (no teammate models), so a renamed model or a missing
    // field changes a figure to 0 instead of breaking the dashboard:
    //
    //   vehicles            plate_number, department
    //   fuel_logs           cost, distance_delta, logged_at (legacy filled_at / total_cost)
    //   toll_expenses       amount, logged_at
    //   tire_events         posted_cost, created_at
    //   work_orders         Completed / Closed: posted_cost, else cost, else parts + labour
    //   spare_parts         unit_cost, for parts lines saved without one
    //   insurance_policies  premium_amount prorated over issue_date → expiry_date
    //   trips               distance, only where fuel logs give no km for that month
    //
    // CPK = total_cost / total_km, rounded to 2 decimals; 0.0 when there is no distance.

    /** Cost categories in the fixed order the dashboard draws them. */
    public const CPK_CATEGORIES = [
        'fuel_cost'              => 'Fuel',
        'toll_parking_cost'      => 'Tolls & parking',
        'maintenance_parts_cost' => 'Maintenance & parts',
        'insurance_cost'         => 'Insurance',
        'tire_cost'              => 'Tires',
    ];

    /** Longest date range the dashboard accepts, in months. */
    public const CPK_MAX_MONTHS = 24;

    /** Label for vehicles without a department. */
    public const CPK_UNASSIGNED_DEPARTMENT = 'Unassigned';

    private const CPK_WORK_ORDER_STATUSES = ['Completed', 'Closed'];

    /**
     * Fleet cost and distance for the filters, by vehicle, department and month.
     *
     * @return array{
     *     months: list<string>,
     *     vehicles: list<array<string, mixed>>,
     *     departments: list<array<string, mixed>>,
     *     monthly: list<array<string, mixed>>,
     *     totals: array<string, float>,
     *     highest_vehicle: ?array<string, mixed>,
     *     highest_department: ?array<string, mixed>,
     * }
     */
    public function fleetCostAnalytics(Carbon $start, Carbon $end, ?string $vehicleId = null, ?string $department = null): array
    {
        $start  = $start->copy()->startOfDay();
        $end    = $end->copy()->endOfDay();
        $months = $this->cpkMonths($start, $end);

        $vehicles = $this->cpkVehicles($vehicleId, $department);

        // vehicle id => month => figures
        $buckets = [];

        foreach (array_keys($vehicles) as $id) {
            foreach ($months as $month) {
                $buckets[$id][$month] = $this->cpkEmptyFigures() + ['fuel_km' => 0.0, 'trip_km' => 0.0];
            }
        }

        if ($vehicles !== []) {
            $ids = $this->cpkIdVariants(array_keys($vehicles));

            foreach ($this->cpkFuel($ids, $start, $end) as [$id, $month, $cost, $km]) {
                $this->cpkAdd($buckets, $id, $month, 'fuel_cost', $cost);
                $this->cpkAdd($buckets, $id, $month, 'fuel_km', $km);
            }

            foreach ($this->cpkTolls($ids, $start, $end) as [$id, $month, $amount]) {
                $this->cpkAdd($buckets, $id, $month, 'toll_parking_cost', $amount);
            }

            foreach ($this->cpkTires($ids, $start, $end) as [$id, $month, $cost]) {
                $this->cpkAdd($buckets, $id, $month, 'tire_cost', $cost);
            }

            foreach ($this->cpkWorkOrders($ids, $start, $end) as [$id, $month, $cost]) {
                $this->cpkAdd($buckets, $id, $month, 'maintenance_parts_cost', $cost);
            }

            foreach ($this->cpkInsurance($ids, $start, $end, $months) as [$id, $month, $cost]) {
                $this->cpkAdd($buckets, $id, $month, 'insurance_cost', $cost);
            }

            foreach ($this->cpkTripDistances($ids, $start, $end) as [$id, $month, $km]) {
                $this->cpkAdd($buckets, $id, $month, 'trip_km', $km);
            }
        }

        $vehicleRows = [];
        $monthly     = array_fill_keys($months, $this->cpkEmptyFigures());

        foreach ($vehicles as $id => $vehicle) {
            $row     = $this->cpkEmptyFigures();
            $sources = [];

            foreach ($buckets[$id] as $month => $figures) {
                // Fuel-log distance first; completed-trip distance only for months with none.
                $km = $figures['fuel_km'] > 0 ? $figures['fuel_km'] : $figures['trip_km'];

                if ($km > 0) {
                    $sources[$figures['fuel_km'] > 0 ? 'fuel' : 'trips'] = true;
                }

                foreach (array_keys(self::CPK_CATEGORIES) as $category) {
                    $row[$category]             += $figures[$category];
                    $monthly[$month][$category] += $figures[$category];
                }

                $row['total_km']             += $km;
                $monthly[$month]['total_km'] += $km;
            }

            $vehicleRows[] = $vehicle + $this->cpkFinish($row) + [
                'km_source' => match (true) {
                    count($sources) === 2   => 'mixed',
                    isset($sources['fuel'])  => 'fuel',
                    isset($sources['trips']) => 'trips',
                    default                  => 'none',
                },
            ];
        }

        usort($vehicleRows, fn (array $a, array $b) => [$b['total_cost'], $a['plate']] <=> [$a['total_cost'], $b['plate']]);

        $departments = [];

        foreach ($vehicleRows as $row) {
            $name                = $row['department'];
            $departments[$name] ??= ['department' => $name, 'vehicle_count' => 0] + $this->cpkEmptyFigures();
            $departments[$name]['vehicle_count']++;

            foreach ([...array_keys(self::CPK_CATEGORIES), 'total_km'] as $field) {
                $departments[$name][$field] += $row[$field];
            }
        }

        $departmentRows = array_map(fn (array $row) => $this->cpkFinish($row), array_values($departments));
        usort($departmentRows, fn (array $a, array $b) => [$b['total_cost'], $a['department']] <=> [$a['total_cost'], $b['department']]);

        $monthlyRows = [];

        foreach ($monthly as $month => $figures) {
            $monthlyRows[] = ['month' => $month, 'label' => Carbon::createFromFormat('!Y-m', $month)->format('M Y')] + $this->cpkFinish($figures);
        }

        $totals = $this->cpkFinish(array_reduce(
            $vehicleRows,
            function (array $carry, array $row) {
                foreach ([...array_keys(self::CPK_CATEGORIES), 'total_km'] as $field) {
                    $carry[$field] += $row[$field];
                }

                return $carry;
            },
            $this->cpkEmptyFigures(),
        ));

        $highestVehicle    = $vehicleRows[0] ?? null;
        $highestDepartment = $departmentRows[0] ?? null;

        return [
            'months'             => $months,
            'vehicles'           => $vehicleRows,
            'departments'        => $departmentRows,
            'monthly'            => $monthlyRows,
            'totals'             => $totals,
            'highest_vehicle'    => ($highestVehicle['total_cost'] ?? 0) > 0 ? $highestVehicle : null,
            'highest_department' => ($highestDepartment['total_cost'] ?? 0) > 0 ? $highestDepartment : null,
        ];
    }

    /**
     * Km per vehicle for a date range, by the same rule as fleetCostAnalytics: fuel-log
     * distance for each month, completed-trip distance only for months with none.
     *
     * @param  list<string>  $vehicleIds
     * @return array<string, float> vehicle id => km
     */
    public function vehicleDistances(array $vehicleIds, Carbon $start, Carbon $end): array
    {
        if ($vehicleIds === []) {
            return [];
        }

        $start = $start->copy()->startOfDay();
        $end   = $end->copy()->endOfDay();
        $ids   = $this->cpkIdVariants($vehicleIds);
        $fuel  = $trips = [];

        foreach ($this->cpkFuel($ids, $start, $end) as [$id, $month, , $km]) {
            $fuel[$id][$month] = ($fuel[$id][$month] ?? 0.0) + $km;
        }

        foreach ($this->cpkTripDistances($ids, $start, $end) as [$id, $month, $km]) {
            $trips[$id][$month] = ($trips[$id][$month] ?? 0.0) + $km;
        }

        $result = [];

        foreach ($vehicleIds as $id) {
            $months = array_unique([...array_keys($fuel[$id] ?? []), ...array_keys($trips[$id] ?? [])]);
            $result[$id] = (float) array_sum(array_map(
                fn (string $month) => ($fuel[$id][$month] ?? 0.0) > 0 ? $fuel[$id][$month] : ($trips[$id][$month] ?? 0.0),
                $months,
            ));
        }

        return $result;
    }

    /**
     * Vehicles and departments for the dashboard filters.
     *
     * @return array{vehicles: list<array{vehicle_id: string, plate: string, department: string, retired: bool}>, departments: list<string>}
     */
    public function cpkFilterOptions(): array
    {
        $vehicles = array_values($this->cpkVehicles(null, null));

        usort($vehicles, fn (array $a, array $b) => [$a['retired'], $a['plate']] <=> [$b['retired'], $b['plate']]);

        $departments = array_values(array_unique(array_column($vehicles, 'department')));
        sort($departments, SORT_NATURAL | SORT_FLAG_CASE);

        return ['vehicles' => $vehicles, 'departments' => $departments];
    }

    /** CPK rule: 2 decimals, 0.0 when no distance was driven. */
    public static function costPerKm(float $totalCost, float $totalKm): float
    {
        return $totalKm > 0 ? round($totalCost / $totalKm, 2) : 0.0;
    }

    // -----------------------------------------------------------------------
    // Feature 17 — collection reads
    // -----------------------------------------------------------------------

    /**
     * Vehicles matching the filters, soft-deleted ones included (their costs
     * in the period are still real) and flagged as retired.
     *
     * @return array<string, array{vehicle_id: string, plate: string, department: string, retired: bool}>
     */
    private function cpkVehicles(?string $vehicleId, ?string $department): array
    {
        $query = DB::connection('mongodb')->table('vehicles');

        if ($vehicleId !== null && $vehicleId !== '') {
            $query->where('_id', $vehicleId);
        }

        if ($department !== null && $department !== '') {
            if ($department === self::CPK_UNASSIGNED_DEPARTMENT) {
                $query->where(fn ($q) => $q->whereNull('department')->orWhere('department', '')->orWhere('department', self::CPK_UNASSIGNED_DEPARTMENT));
            } else {
                $query->where('department', $department);
            }
        }

        $vehicles = [];

        foreach ($query->get(['_id', 'plate_number', 'registration_number', 'department', 'deleted_at']) as $vehicle) {
            $id = isset($vehicle->id) ? (string) $vehicle->id : '';

            if ($id === '') {
                continue;
            }

            $department = trim((string) ($vehicle->department ?? ''));

            $vehicles[$id] = [
                'vehicle_id' => $id,
                'plate'      => trim((string) ($vehicle->plate_number ?? $vehicle->registration_number ?? '')) ?: 'Vehicle '.substr($id, -6),
                'department' => $department !== '' ? $department : self::CPK_UNASSIGNED_DEPARTMENT,
                'retired'    => ! empty($vehicle->deleted_at),
            ];
        }

        return $vehicles;
    }

    /** @return iterable<array{0: string, 1: string, 2: float, 3: float}> vehicle id, month, cost, km */
    private function cpkFuel(array $ids, Carbon $start, Carbon $end): iterable
    {
        $range = ['$gte' => new UTCDateTime($start), '$lte' => new UTCDateTime($end)];

        $rows = $this->cpkAggregate('fuel_logs', [
            ['$match' => [
                'vehicle_id' => ['$in' => $ids],
                '$or'        => [
                    ['logged_at' => $range],
                    ['logged_at' => null, 'filled_at' => $range], // base-template documents
                ],
            ]],
            ['$group' => [
                '_id' => [
                    'vehicle' => ['$toString' => '$vehicle_id'],
                    'month'   => $this->cpkMonthExpression(['$ifNull' => ['$logged_at', '$filled_at']]),
                ],
                'cost' => ['$sum' => ['$ifNull' => ['$cost', '$total_cost']]],
                'km'   => ['$sum' => ['$cond' => [
                    ['$and' => [['$isNumber' => '$distance_delta'], ['$gt' => ['$distance_delta', 0]]]],
                    '$distance_delta',
                    0,
                ]]],
            ]],
        ]);

        foreach ($rows as $row) {
            yield [$row['_id']['vehicle'], $row['_id']['month'], (float) $row['cost'], (float) $row['km']];
        }
    }

    /** @return iterable<array{0: string, 1: string, 2: float}> vehicle id, month, amount */
    private function cpkTolls(array $ids, Carbon $start, Carbon $end): iterable
    {
        $rows = $this->cpkAggregate('toll_expenses', [
            ['$match' => [
                'vehicle_id' => ['$in' => $ids],
                'logged_at'  => ['$gte' => new UTCDateTime($start), '$lte' => new UTCDateTime($end)],
                'deleted_at' => null,
            ]],
            ['$group' => [
                '_id'    => ['vehicle' => ['$toString' => '$vehicle_id'], 'month' => $this->cpkMonthExpression('$logged_at')],
                'amount' => ['$sum' => '$amount'],
            ]],
        ]);

        foreach ($rows as $row) {
            yield [$row['_id']['vehicle'], $row['_id']['month'], (float) $row['amount']];
        }
    }

    /** Tire purchase and service costs posted by the tire lifecycle. @return iterable<array{0: string, 1: string, 2: float}> */
    private function cpkTires(array $ids, Carbon $start, Carbon $end): iterable
    {
        $rows = $this->cpkAggregate('tire_events', [
            ['$match' => [
                'vehicle_id' => ['$in' => $ids],
                'created_at' => ['$gte' => new UTCDateTime($start), '$lte' => new UTCDateTime($end)],
            ]],
            ['$group' => [
                '_id'    => ['vehicle' => ['$toString' => '$vehicle_id'], 'month' => $this->cpkMonthExpression('$created_at')],
                'amount' => ['$sum' => '$posted_cost'],
            ]],
        ]);

        foreach ($rows as $row) {
            yield [$row['_id']['vehicle'], $row['_id']['month'], (float) $row['amount']];
        }
    }

    /**
     * Completed or closed work orders, dated by when their cost was booked
     * (cost_posted_at, then closed_at, completed_date, updated_at). Cost is the
     * posted cost, else the stored cost, else parts consumed plus labour, with
     * parts priced from spare_parts when a line has no unit cost.
     *
     * @return list<array{0: string, 1: string, 2: float}> vehicle id, month, cost
     */
    private function cpkWorkOrders(array $ids, Carbon $start, Carbon $end): array
    {
        $dateFields = ['cost_posted_at', 'closed_at', 'completed_date', 'updated_at'];
        $range      = ['$gte' => new UTCDateTime($start), '$lte' => new UTCDateTime($end)];

        $orders = DB::connection('mongodb')->getCollection('work_orders')->find(
            [
                'vehicle_id' => ['$in' => $ids],
                'status'     => ['$in' => self::CPK_WORK_ORDER_STATUSES],
                'deleted_at' => null,
                '$or'        => array_map(fn (string $field) => [$field => $range], $dateFields),
            ],
            [
                'projection' => array_fill_keys(['vehicle_id', 'posted_cost', 'cost', 'labor_cost', 'parts_consumed', ...$dateFields], 1),
                'typeMap'    => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
            ],
        )->toArray();

        $orders = array_map(function (array $order) {
            $parts = $order['parts_consumed'] ?? [];

            // The WorkOrder model's array cast may have stored the list as JSON text.
            if (is_string($parts)) {
                $parts = json_decode($parts, true);
            }

            $order['parts_consumed'] = is_array($parts) ? array_values(array_filter($parts, 'is_array')) : [];

            return $order;
        }, $orders);

        $unitCosts = $this->cpkSparePartUnitCosts($orders);
        $result    = [];

        foreach ($orders as $order) {
            $bookedAt = null;

            foreach ($dateFields as $field) {
                if (($order[$field] ?? null) instanceof UTCDateTime) {
                    $bookedAt = Carbon::instance($order[$field]->toDateTime())->setTimezone(config('app.timezone'));
                    break;
                }
            }

            if ($bookedAt === null || $bookedAt->lt($start) || $bookedAt->gt($end)) {
                continue;
            }

            $cost = $this->cpkNumber($order['posted_cost'] ?? null) ?? $this->cpkNumber($order['cost'] ?? null);

            if ($cost === null || $cost <= 0) {
                $cost = (float) ($this->cpkNumber($order['labor_cost'] ?? null) ?? 0);

                foreach ($order['parts_consumed'] as $line) {
                    $unitCost = $this->cpkNumber($line['unit_cost'] ?? null)
                        ?? $unitCosts[(string) ($line['spare_part_id'] ?? '')]
                        ?? 0.0;
                    $cost += (float) ($this->cpkNumber($line['qty'] ?? $line['quantity'] ?? null) ?? 0) * $unitCost;
                }
            }

            if ($cost > 0) {
                $result[] = [$this->cpkIdString($order['vehicle_id'] ?? null), $bookedAt->format('Y-m'), $cost];
            }
        }

        return $result;
    }

    /** @return array<string, float> spare_parts id => unit_cost, for parts lines saved without a price */
    private function cpkSparePartUnitCosts(array $orders): array
    {
        $missing = [];

        foreach ($orders as $order) {
            foreach ($order['parts_consumed'] as $line) {
                $partId = (string) ($line['spare_part_id'] ?? '');

                if ($this->cpkNumber($line['unit_cost'] ?? null) === null && preg_match('/^[a-f0-9]{24}$/i', $partId)) {
                    $missing[$partId] = new ObjectId($partId);
                }
            }
        }

        if ($missing === []) {
            return [];
        }

        $prices = [];

        foreach (DB::connection('mongodb')->getCollection('spare_parts')->find(
            ['_id' => ['$in' => array_values($missing)]],
            ['projection' => ['unit_cost' => 1], 'typeMap' => ['root' => 'array', 'document' => 'array']],
        ) as $part) {
            $prices[(string) $part['_id']] = (float) ($this->cpkNumber($part['unit_cost'] ?? null) ?? 0);
        }

        return $prices;
    }

    /**
     * Policy premiums spread evenly over the policy term (issue_date to
     * expiry_date; a year before expiry when issue_date is missing), counting
     * only the part of each month inside the selected range. Cancelled and
     * deleted policies, and policies without a premium, add nothing.
     *
     * @return list<array{0: string, 1: string, 2: float}> vehicle id, month, prorated premium
     */
    private function cpkInsurance(array $ids, Carbon $start, Carbon $end, array $months): array
    {
        $policies = DB::connection('mongodb')->getCollection('insurance_policies')->find(
            [
                'vehicle_id'  => ['$in' => $ids],
                'deleted_at'  => null,
                'status'      => ['$ne' => 'Cancelled'],
                'expiry_date' => ['$gte' => new UTCDateTime($start)],
            ],
            [
                'projection' => ['vehicle_id' => 1, 'premium_amount' => 1, 'issue_date' => 1, 'expiry_date' => 1],
                'typeMap'    => ['root' => 'array', 'document' => 'array'],
            ],
        );

        $timezone = config('app.timezone');
        $result   = [];

        foreach ($policies as $policy) {
            $premium = $this->cpkNumber($policy['premium_amount'] ?? null);

            if ($premium === null || $premium <= 0 || ! (($policy['expiry_date'] ?? null) instanceof UTCDateTime)) {
                continue;
            }

            $termEnd   = Carbon::instance($policy['expiry_date']->toDateTime())->setTimezone($timezone);
            $termStart = ($policy['issue_date'] ?? null) instanceof UTCDateTime
                ? Carbon::instance($policy['issue_date']->toDateTime())->setTimezone($timezone)
                : $termEnd->copy()->subYear();

            $termSeconds = $termEnd->getTimestamp() - $termStart->getTimestamp();

            if ($termSeconds <= 0 || $termStart->gt($end)) {
                continue;
            }

            $perSecond = $premium / $termSeconds;
            $vehicleId = $this->cpkIdString($policy['vehicle_id'] ?? null);

            foreach ($months as $month) {
                $monthStart = Carbon::createFromFormat('!Y-m', $month, $timezone);
                $from       = max($termStart->getTimestamp(), $start->getTimestamp(), $monthStart->getTimestamp());
                $to         = min($termEnd->getTimestamp(), $end->getTimestamp(), $monthStart->copy()->endOfMonth()->getTimestamp());

                if ($to > $from) {
                    $result[] = [$vehicleId, $month, ($to - $from) * $perSecond];
                }
            }
        }

        return $result;
    }

    /**
     * Distance of completed trips, dated by actual_end_time: the odometer
     * difference when recorded, else route_details.distance_km, else distance_km.
     *
     * @return list<array{0: string, 1: string, 2: float}> vehicle id, month, km
     */
    private function cpkTripDistances(array $ids, Carbon $start, Carbon $end): array
    {
        $trips = DB::connection('mongodb')->getCollection('trips')->find(
            [
                'vehicle_id'      => ['$in' => $ids],
                'status'          => Trip::STATUS_COMPLETED,
                'deleted_at'      => null,
                'actual_end_time' => ['$gte' => new UTCDateTime($start), '$lte' => new UTCDateTime($end)],
            ],
            [
                'projection' => array_fill_keys(['vehicle_id', 'actual_end_time', 'start_odometer_km', 'end_odometer_km', 'route_details', 'distance_km'], 1),
                'typeMap'    => ['root' => 'array', 'document' => 'array'],
            ],
        );

        $timezone = config('app.timezone');
        $result   = [];

        foreach ($trips as $trip) {
            $odometer = ($this->cpkNumber($trip['end_odometer_km'] ?? null) ?? 0) - ($this->cpkNumber($trip['start_odometer_km'] ?? null) ?? 0);
            $route    = $trip['route_details'] ?? [];

            if (is_string($route)) {
                $route = json_decode($route, true) ?: [];
            }

            $km = match (true) {
                ($this->cpkNumber($trip['start_odometer_km'] ?? null) ?? 0) > 0 && $odometer > 0 => $odometer,
                ($this->cpkNumber($route['distance_km'] ?? null) ?? 0) > 0                       => $this->cpkNumber($route['distance_km']),
                default                                                                         => $this->cpkNumber($trip['distance_km'] ?? null) ?? 0.0,
            };

            if ($km > 0) {
                $endedAt  = Carbon::instance($trip['actual_end_time']->toDateTime())->setTimezone($timezone);
                $result[] = [$this->cpkIdString($trip['vehicle_id'] ?? null), $endedAt->format('Y-m'), $km];
            }
        }

        return $result;
    }

    // -----------------------------------------------------------------------
    // Feature 17 — helpers
    // -----------------------------------------------------------------------

    private function cpkAggregate(string $collection, array $pipeline): array
    {
        return DB::connection('mongodb')->getCollection($collection)
            ->aggregate($pipeline, ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']])
            ->toArray();
    }

    /** $dateToString in the app timezone, so a refuel at 00:30 local lands in the right month. */
    private function cpkMonthExpression(mixed $date): array
    {
        return ['$dateToString' => ['format' => '%Y-%m', 'date' => $date, 'timezone' => config('app.timezone')]];
    }

    /** @return list<string> YYYY-MM from $start to $end inclusive */
    private function cpkMonths(Carbon $start, Carbon $end): array
    {
        $months = [];
        $cursor = $start->copy()->startOfMonth();

        while ($cursor->lte($end) && count($months) < self::CPK_MAX_MONTHS) {
            $months[] = $cursor->format('Y-m');
            $cursor->addMonthNoOverflow();
        }

        return $months;
    }

    /** vehicle_id is a string in FleetCare documents; older imports may hold an ObjectId. Match both. */
    private function cpkIdVariants(array $ids): array
    {
        $variants = [];

        foreach ($ids as $id) {
            $variants[] = $id;

            if (preg_match('/^[a-f0-9]{24}$/i', $id)) {
                $variants[] = new ObjectId($id);
            }
        }

        return $variants;
    }

    private function cpkIdString(mixed $id): string
    {
        return $id === null ? '' : (string) $id;
    }

    /** Numbers stored as int, float, numeric string or Decimal128; anything else is null. */
    private function cpkNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if ($value instanceof Decimal128 || (is_string($value) && is_numeric(trim($value)))) {
            return (float) (string) $value;
        }

        return null;
    }

    /** Adds to a vehicle-month bucket, ignoring vehicles or months outside the filters. */
    private function cpkAdd(array &$buckets, string $vehicleId, string $month, string $field, float $value): void
    {
        if (isset($buckets[$vehicleId][$month]) && is_finite($value)) {
            $buckets[$vehicleId][$month][$field] += $value;
        }
    }

    private function cpkEmptyFigures(): array
    {
        return array_fill_keys([...array_keys(self::CPK_CATEGORIES), 'total_km'], 0.0);
    }

    /** Rounds the figures and adds total_cost and cpk. */
    private function cpkFinish(array $row): array
    {
        foreach (array_keys(self::CPK_CATEGORIES) as $category) {
            $row[$category] = round($row[$category], 2);
        }

        $row['total_km']   = round($row['total_km'], 1);
        $row['total_cost'] = round(array_sum(array_intersect_key($row, self::CPK_CATEGORIES)), 2);
        $row['cpk']        = self::costPerKm($row['total_cost'], $row['total_km']);

        return $row;
    }
}
