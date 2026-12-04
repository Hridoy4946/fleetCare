<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\DriverScore;
use App\Support\MongoIndexes;
use DateTimeInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use Throwable;

/**
 * DriverScoreService — Feature 16: driver safety and performance scorecard.
 *
 * Builds one DriverScore per driver per month from four collections owned by
 * other features. They are read with plain query-builder calls on the mongodb
 * connection, never through teammates' models, so a renamed model, a missing
 * field or an empty collection lowers nothing and breaks nothing:
 *
 *   telematics_events (Member 2)  speeding / harsh_braking events
 *   trips             (Member 2)  delivered trips and their deadline
 *   incidents         (Feature 13) collisions, near misses, breakdowns
 *   fuel_logs         (Feature 7)  km/L shortfall against the moving average
 *
 * Component scores (0–100) and default weights:
 *   telematics   35%  100 − 5 per speeding − 4 per harsh braking event
 *   punctuality  25%  % of delivered trips finished by their deadline (100 with no trips)
 *   incidents    25%  100 − 30 per collision − 15 per near miss − 5 per breakdown
 *   fuel         15%  100 − 2 × average km/L shortfall (%) per refuel
 *
 * Member 2's DispatchService can call DriverScoreService::evaluateDispatchWarning()
 * to show a warning when choosing a driver. It never throws and never blocks.
 */
class DriverScoreService
{
    public const TELEMATICS_PENALTIES = [
        'speeding'      => 5.0,
        'harsh_braking' => 4.0,
    ];

    public const INCIDENT_PENALTIES = [
        'collision' => 30.0,
        'near_miss' => 15.0,
        'breakdown' => 5.0,
    ];

    /** Points lost per percentage point of average fuel-efficiency shortfall. */
    public const FUEL_PENALTY_PER_PERCENT = 2.0;

    public const DEFAULT_WEIGHTS = [
        'telematics' => 0.35,
        'on_time'    => 0.25,
        'incidents'  => 0.25,
        'fuel'       => 0.15,
    ];

    public const DEFAULT_WARNING_THRESHOLD = 60.0;

    /** Trip statuses that never count as delivered, compared in lower case. */
    private const UNDELIVERED_STATUSES = ['scheduled', 'in progress', 'in_progress', 'cancelled', 'canceled'];

    private static bool $indexesEnsured = false;

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Compute and upsert the scorecard for one driver and month.
     *
     * @throws InvalidArgumentException when $period is not YYYY-MM
     */
    public function recalculate(string $driverId, string $period): DriverScore
    {
        $attributes = $this->compute($driverId, $period);

        $this->ensureIndexes();

        $set = $attributes;
        $set['computed_at'] = new UTCDateTime($attributes['computed_at']);
        $set['updated_at']  = $set['computed_at'];

        DB::connection('mongodb')->getCollection('driver_scores')->updateOne(
            ['driver_id' => $attributes['driver_id'], 'period' => $attributes['period']],
            ['$set' => $set, '$setOnInsert' => ['created_at' => $set['computed_at']]],
            ['upsert' => true],
        );

        return DriverScore::query()
            ->forDriver($attributes['driver_id'])
            ->forPeriod($attributes['period'])
            ->firstOrFail();
    }

    /**
     * Recalculate every driver on the roster (soft-deleted drivers excluded).
     * One driver's failure is logged and skipped so the rest still update.
     *
     * @return array{updated: int, failed: list<string>}
     */
    public function recalculateAll(string $period): array
    {
        $this->assertPeriod($period);

        $updated = 0;
        $failed  = [];

        // getKey(), not pluck('_id'): laravel-mongodb 5 renames _id to id in query results.
        $driverIds = Driver::query()->get(['_id'])->map(fn (Driver $driver) => (string) $driver->getKey());

        foreach ($driverIds as $driverId) {
            try {
                $this->recalculate($driverId, $period);
                $updated++;
            } catch (Throwable $e) {
                $failed[] = $driverId;
                Log::warning('Driver score recalculation failed.', [
                    'driver_id' => $driverId,
                    'period'    => $period,
                    'error'     => $e->getMessage(),
                ]);
            }
        }

        return ['updated' => $updated, 'failed' => $failed];
    }

    /**
     * Build the scorecard attributes without saving them.
     *
     * @return array{driver_id: string, period: string, metrics: array, component_scores: array,
     *               composite_score: float, grade: string, dispatch_warning: bool, computed_at: Carbon}
     *
     * @throws InvalidArgumentException when $period is not YYYY-MM
     */
    public function compute(string $driverId, string $period): array
    {
        $this->assertPeriod($period);

        $driverId = trim($driverId);

        if ($driverId === '') {
            throw new InvalidArgumentException('A driver id is required.');
        }

        $from     = DriverScore::periodStart($period);
        $to       = DriverScore::periodEnd($period);
        $ids      = $this->idVariants($driverId);

        $trips      = $this->tripsTouchingPeriod($ids, $from, $to);
        $punctual   = $this->punctuality($trips, $from, $to);
        $telematics = $this->telematicsCounts($ids, $trips->pluck('id')->all(), $from, $to);
        $incidents  = $this->incidentCounts($ids, $from, $to);
        $fuel       = $this->fuelShortfall($ids, $from, $to);

        $components = [
            'telematics_score'      => self::telematicsScore($telematics['speeding'], $telematics['harsh_braking']),
            'punctuality_score'     => self::punctualityScore($punctual['total'], $punctual['on_time']),
            'safety_incident_score' => self::incidentScore($incidents),
            'fuel_efficiency_score' => self::fuelScore($fuel),
        ];

        $composite = self::compositeScore($components, self::weights());

        return [
            'driver_id' => $driverId,
            'period'    => $period,
            'metrics'   => [
                'total_trips'                => $punctual['total'],
                'on_time_trips'              => $punctual['on_time'],
                'on_time_rate'               => $punctual['total'] > 0 ? round($punctual['on_time'] / $punctual['total'] * 100, 1) : 100.0,
                'speeding_events'            => $telematics['speeding'],
                'harsh_braking_events'       => $telematics['harsh_braking'],
                'incident_count'             => array_sum($incidents),
                'avg_fuel_deviation_percent' => round($fuel, 1),
            ],
            'component_scores' => $components,
            'composite_score'  => $composite,
            'grade'            => DriverScore::gradeFor($composite),
            'dispatch_warning' => $composite < self::warningThreshold(),
            'computed_at'      => now(),
        ];
    }

    /**
     * Dispatch hook for Member 2. Uses the driver's latest saved score from
     * this month or last month; with none saved, scores the current month on
     * the fly without saving it.
     *
     * Never throws: if scoring fails the driver is reported without a warning,
     * so a scorecard problem can never stop a dispatch.
     *
     * @return array{has_warning: bool, score: float, reason: ?string}
     */
    public static function evaluateDispatchWarning(string $driverId): array
    {
        try {
            $service = app(self::class);

            $saved = DriverScore::query()
                ->forDriver(trim($driverId))
                ->where('period', '>=', now()->subMonthNoOverflow()->format(DriverScore::PERIOD_FORMAT))
                ->orderByDesc('period')
                ->first();

            $score = $saved
                ? [
                    'period'           => $saved->period,
                    'composite_score'  => (float) $saved->composite_score,
                    'grade'            => (string) $saved->grade,
                    'component_scores' => (array) $saved->component_scores,
                ]
                : $service->compute($driverId, DriverScore::currentPeriod());

            $composite = (float) $score['composite_score'];
            $threshold = self::warningThreshold();

            if ($composite >= $threshold) {
                return ['has_warning' => false, 'score' => $composite, 'reason' => null];
            }

            return [
                'has_warning' => true,
                'score'       => $composite,
                'reason'      => self::warningReason($score, $threshold),
            ];
        } catch (Throwable $e) {
            Log::warning('Driver score dispatch check failed; no warning shown.', [
                'driver_id' => $driverId,
                'error'     => $e->getMessage(),
            ]);

            return ['has_warning' => false, 'score' => 100.0, 'reason' => null];
        }
    }

    // -----------------------------------------------------------------------
    // Scoring rules (pure, so they can be checked without a database)
    // -----------------------------------------------------------------------

    public static function telematicsScore(int $speeding, int $harshBraking): float
    {
        return self::clamp(100
            - $speeding * self::TELEMATICS_PENALTIES['speeding']
            - $harshBraking * self::TELEMATICS_PENALTIES['harsh_braking']);
    }

    public static function punctualityScore(int $deliveredTrips, int $onTimeTrips): float
    {
        if ($deliveredTrips <= 0) {
            return 100.0;
        }

        return self::clamp($onTimeTrips / $deliveredTrips * 100);
    }

    /** @param  array<string, int>  $countsByCategory  collision / near_miss / breakdown => count */
    public static function incidentScore(array $countsByCategory): float
    {
        $penalty = 0.0;

        foreach (self::INCIDENT_PENALTIES as $category => $points) {
            $penalty += ((int) ($countsByCategory[$category] ?? 0)) * $points;
        }

        return self::clamp(100 - $penalty);
    }

    /** @param  float  $avgShortfallPercent  average km/L shortfall per refuel, in percent */
    public static function fuelScore(float $avgShortfallPercent): float
    {
        return self::clamp(100 - max(0.0, $avgShortfallPercent * self::FUEL_PENALTY_PER_PERCENT));
    }

    /**
     * @param  array<string, float>  $components  DriverScore::COMPONENTS keys => 0–100
     * @param  array<string, float>  $weights     score_weights keys => weight, summing to 1
     */
    public static function compositeScore(array $components, array $weights): float
    {
        $total = 0.0;

        foreach (DriverScore::COMPONENT_WEIGHT_KEYS as $component => $weightKey) {
            $total += ((float) ($components[$component] ?? 0)) * ((float) ($weights[$weightKey] ?? 0));
        }

        return self::clamp($total);
    }

    /**
     * Weights from config('motiur.score_weights'), normalised to sum to 1 so a
     * mistyped config cannot push scores past 100.
     *
     * @return array<string, float>
     */
    public static function weights(): array
    {
        $configured = (array) config('motiur.score_weights', []);
        $weights    = [];

        foreach (self::DEFAULT_WEIGHTS as $key => $default) {
            $value         = $configured[$key] ?? $default;
            $weights[$key] = is_numeric($value) && $value >= 0 ? (float) $value : $default;
        }

        $sum = array_sum($weights);

        if ($sum <= 0) {
            return self::DEFAULT_WEIGHTS;
        }

        return array_map(fn (float $weight) => $weight / $sum, $weights);
    }

    public static function warningThreshold(): float
    {
        return (float) config(
            'motiur.driver_score_warning_threshold',
            config('fleetcare.driver_score_warning_threshold', self::DEFAULT_WARNING_THRESHOLD),
        );
    }

    // -----------------------------------------------------------------------
    // Cross-module reads (defensive: missing fields and empty collections are fine)
    // -----------------------------------------------------------------------

    /**
     * The driver's trips with any timestamp inside the period. Accepts both
     * the current trip fields (actual_end_time, scheduled_end_time) and the
     * delivered_at / scheduled_end_at names some feeds use.
     *
     * @param  list<string|ObjectId>  $ids
     * @return Collection<int, object>
     */
    private function tripsTouchingPeriod(array $ids, Carbon $from, Carbon $to): Collection
    {
        $timestamps = ['scheduled_time', 'actual_start_time', 'actual_end_time', 'scheduled_end_time', 'delivered_at', 'scheduled_end_at'];

        return $this->table('trips')
            ->whereIn('driver_id', $ids)
            ->whereNull('deleted_at')
            ->where(function (QueryBuilder $query) use ($timestamps, $from, $to) {
                foreach ($timestamps as $field) {
                    $query->orWhereBetween($field, [$from, $to]);
                }
            })
            ->get(['_id', 'status', 'actual_end_time', 'delivered_at', 'scheduled_end_time', 'scheduled_end_at'])
            ->map(function ($trip) {
                $trip->id = isset($trip->id) ? (string) $trip->id : null;

                return $trip;
            })
            ->filter(fn ($trip) => $trip->id !== null)
            ->values();
    }

    /**
     * Delivered trips are those with a delivery time inside the period and a
     * status other than scheduled, in progress or cancelled. A trip with no
     * recorded deadline counts as on time: there was nothing to miss.
     *
     * @param  Collection<int, object>  $trips
     * @return array{total: int, on_time: int}
     */
    private function punctuality(Collection $trips, Carbon $from, Carbon $to): array
    {
        $total  = 0;
        $onTime = 0;

        foreach ($trips as $trip) {
            $status = strtolower(trim((string) ($trip->status ?? '')));

            if (in_array($status, self::UNDELIVERED_STATUSES, true)) {
                continue;
            }

            $deliveredAt = $this->toCarbon($trip->actual_end_time ?? null) ?? $this->toCarbon($trip->delivered_at ?? null);

            if ($deliveredAt === null || $deliveredAt->lt($from) || $deliveredAt->gt($to)) {
                continue;
            }

            $deadline = $this->toCarbon($trip->scheduled_end_time ?? null) ?? $this->toCarbon($trip->scheduled_end_at ?? null);

            $total++;

            if ($deadline === null || $deliveredAt->lte($deadline)) {
                $onTime++;
            }
        }

        return ['total' => $total, 'on_time' => $onTime];
    }

    /**
     * Events are matched on driver_id, or on trip_id for older events written
     * before the feed stored the driver.
     *
     * @param  list<string|ObjectId>  $ids
     * @param  list<string>           $tripIds
     * @return array{speeding: int, harsh_braking: int}
     */
    private function telematicsCounts(array $ids, array $tripIds, Carbon $from, Carbon $to): array
    {
        $types = $this->table('telematics_events')
            ->whereIn('event_type', array_keys(self::TELEMATICS_PENALTIES))
            ->whereBetween('recorded_at', [$from, $to])
            ->where(function (QueryBuilder $query) use ($ids, $tripIds) {
                $query->whereIn('driver_id', $ids);

                if ($tripIds !== []) {
                    $query->orWhereIn('trip_id', $tripIds);
                }
            })
            ->get(['event_type'])
            ->countBy(fn ($event) => (string) ($event->event_type ?? ''));

        return [
            'speeding'      => (int) $types->get('speeding', 0),
            'harsh_braking' => (int) $types->get('harsh_braking', 0),
        ];
    }

    /**
     * Incidents in the period by category. An incident closed with the driver
     * explicitly cleared (investigation.driver_at_fault === false) is not
     * counted against them; open incidents and at-fault closures are.
     *
     * @param  list<string|ObjectId>  $ids
     * @return array<string, int>  collision / near_miss / breakdown => count
     */
    private function incidentCounts(array $ids, Carbon $from, Carbon $to): array
    {
        $counts = array_fill_keys(array_keys(self::INCIDENT_PENALTIES), 0);

        $incidents = $this->table('incidents')
            ->whereIn('driver_id', $ids)
            ->whereIn('category', array_keys(self::INCIDENT_PENALTIES))
            ->whereBetween('occurred_at', [$from, $to])
            ->get(['category', 'investigation']);

        foreach ($incidents as $incident) {
            $investigation = (array) ($incident->investigation ?? []);

            if (array_key_exists('driver_at_fault', $investigation) && $investigation['driver_at_fault'] === false) {
                continue;
            }

            $category = (string) ($incident->category ?? '');

            if (array_key_exists($category, $counts)) {
                $counts[$category]++;
            }
        }

        return $counts;
    }

    /**
     * Average km/L shortfall per refuel, in percent. A refuel at or above its
     * moving average contributes 0, so one good fill cannot hide a bad one and
     * one bad fill among many weighs less. Refuels without both numbers are
     * skipped. Legacy logs that still use filled_at are included.
     *
     * @param  list<string|ObjectId>  $ids
     */
    private function fuelShortfall(array $ids, Carbon $from, Carbon $to): float
    {
        $logs = $this->table('fuel_logs')
            ->whereIn('driver_id', $ids)
            ->where(function (QueryBuilder $query) use ($from, $to) {
                $query->whereBetween('logged_at', [$from, $to])
                    ->orWhereBetween('filled_at', [$from, $to]);
            })
            ->get(['efficiency_km_per_l', 'moving_avg_efficiency']);

        $shortfalls = [];

        foreach ($logs as $log) {
            $efficiency = $log->efficiency_km_per_l ?? null;
            $average    = $log->moving_avg_efficiency ?? null;

            if (! is_numeric($efficiency) || ! is_numeric($average) || (float) $average <= 0) {
                continue;
            }

            $shortfalls[] = max(0.0, ((float) $average - (float) $efficiency) / (float) $average * 100);
        }

        return $shortfalls === [] ? 0.0 : array_sum($shortfalls) / count($shortfalls);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function table(string $collection): QueryBuilder
    {
        return DB::connection('mongodb')->table($collection);
    }

    /**
     * driver_id is written as a string by FleetCare code; older imports may
     * hold an ObjectId. Match both.
     *
     * @return list<string|ObjectId>
     */
    private function idVariants(string $driverId): array
    {
        $ids = [$driverId];

        if (preg_match('/^[a-f0-9]{24}$/i', $driverId) === 1) {
            $ids[] = new ObjectId($driverId);
        }

        return $ids;
    }

    private function toCarbon(mixed $value): ?Carbon
    {
        try {
            return match (true) {
                $value instanceof UTCDateTime       => Carbon::instance($value->toDateTime()),
                $value instanceof DateTimeInterface => Carbon::instance($value),
                is_string($value) && $value !== ''  => Carbon::parse($value),
                is_int($value)                      => Carbon::createFromTimestamp($value),
                default                             => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    private function assertPeriod(string $period): void
    {
        if (! DriverScore::isValidPeriod($period)) {
            throw new InvalidArgumentException("Period must be YYYY-MM, got [{$period}].");
        }
    }

    /** Unique (driver_id, period) for the upsert, plus a leaderboard index. Created once per process. */
    private function ensureIndexes(): void
    {
        if (self::$indexesEnsured) {
            return;
        }

        self::$indexesEnsured = true;

        try {
            $collection = DB::connection('mongodb')->getCollection('driver_scores');

            MongoIndexes::ensure($collection, ['driver_id' => 1, 'period' => 1], ['unique' => true, 'name' => 'driver_scores_driver_period_unique']);
            MongoIndexes::ensure($collection, ['period' => 1, 'composite_score' => -1], ['name' => 'driver_scores_period_leaderboard']);
        } catch (Throwable $e) {
            Log::warning('Could not ensure driver_scores indexes.', ['error' => $e->getMessage()]);
        }
    }

    private static function clamp(float $score): float
    {
        return round(max(0.0, min(100.0, $score)), 1);
    }

    /** @param  array{period: string, composite_score: float, grade: string, component_scores: array}  $score */
    private static function warningReason(array $score, float $threshold): string
    {
        $components = array_intersect_key((array) $score['component_scores'], DriverScore::COMPONENTS);
        asort($components);
        $weakest = array_key_first($components);

        $reason = sprintf(
            'Composite score %.1f (grade %s) for %s is below the %s threshold.',
            $score['composite_score'],
            $score['grade'],
            DriverScore::periodStart($score['period'])->format('M Y'),
            rtrim(rtrim(number_format($threshold, 1), '0'), '.'),
        );

        if ($weakest !== null) {
            $reason .= sprintf(' Weakest area: %s (%.1f).', DriverScore::COMPONENTS[$weakest], $components[$weakest]);
        }

        return $reason;
    }
}
