<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use MongoDB\Laravel\Eloquent\Model;

/**
 * FleetCare — DriverScore Model (Feature 16: driver safety and performance scorecard)
 *
 * One document per driver per calendar month. DriverScoreService builds it
 * from telematics_events, trips, incidents and fuel_logs and upserts it on
 * (driver_id, period), so recalculating a month replaces its document.
 *
 * metrics and component_scores are stored as native embedded BSON objects
 * (no Eloquent array casts), so they stay queryable in MongoDB.
 *
 * @property string              $_id
 * @property string              $driver_id         drivers._id as a string
 * @property string              $period            YYYY-MM, e.g. 2026-11
 * @property array               $metrics           {total_trips, on_time_trips, on_time_rate, speeding_events,
 *                                                   harsh_braking_events, incident_count, avg_fuel_deviation_percent}
 * @property array               $component_scores  {telematics_score, punctuality_score, safety_incident_score,
 *                                                   fuel_efficiency_score}, each 0–100
 * @property float               $composite_score   0–100, weighted sum of the component scores
 * @property string              $grade             A | B | C | D | F
 * @property bool                $dispatch_warning  composite_score is below the warning threshold
 * @property \Carbon\Carbon      $computed_at
 */
class DriverScore extends Model
{
    protected $connection = 'mongodb';

    // laravel-mongodb 5 resolves the collection from $table; $collection is kept
    // for readers used to the older property name.
    protected $table = 'driver_scores';

    protected $collection = 'driver_scores';

    public const PERIOD_FORMAT = 'Y-m';

    public const PERIOD_PATTERN = '/^\d{4}-(0[1-9]|1[0-2])$/';

    /** Lowest composite score for each grade, checked from the top down. */
    public const GRADE_THRESHOLDS = [
        'A' => 90.0,
        'B' => 80.0,
        'C' => 70.0,
        'D' => 60.0,
        'F' => 0.0,
    ];

    /** component_scores key => label, in the order the views draw them. */
    public const COMPONENTS = [
        'telematics_score'      => 'Telematics',
        'punctuality_score'     => 'On-time delivery',
        'safety_incident_score' => 'Incident record',
        'fuel_efficiency_score' => 'Fuel efficiency',
    ];

    /** component_scores key => key in config('motiur.score_weights'). */
    public const COMPONENT_WEIGHT_KEYS = [
        'telematics_score'      => 'telematics',
        'punctuality_score'     => 'on_time',
        'safety_incident_score' => 'incidents',
        'fuel_efficiency_score' => 'fuel',
    ];

    protected $fillable = [
        'driver_id',
        'period',
        'metrics',
        'component_scores',
        'composite_score',
        'grade',
        'dispatch_warning',
        'computed_at',
    ];

    protected $casts = [
        'composite_score'  => 'float',
        'dispatch_warning' => 'boolean',
        'computed_at'      => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Periods and grades
    // -----------------------------------------------------------------------

    public static function isValidPeriod(?string $period): bool
    {
        return is_string($period) && preg_match(self::PERIOD_PATTERN, $period) === 1;
    }

    public static function currentPeriod(): string
    {
        return now()->format(self::PERIOD_FORMAT);
    }

    /** First instant of the period in the app timezone. */
    public static function periodStart(string $period): Carbon
    {
        return Carbon::createFromFormat('!'.self::PERIOD_FORMAT, $period)->startOfMonth();
    }

    /** Last instant of the period in the app timezone. */
    public static function periodEnd(string $period): Carbon
    {
        return self::periodStart($period)->endOfMonth();
    }

    public static function gradeFor(float $score): string
    {
        foreach (self::GRADE_THRESHOLDS as $grade => $minimum) {
            if ($score >= $minimum) {
                return $grade;
            }
        }

        return 'F';
    }

    // -----------------------------------------------------------------------
    // Relationships (read-only lookup into Member 1's drivers collection)
    // -----------------------------------------------------------------------

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    // -----------------------------------------------------------------------
    // Scopes and access (role helpers shared with Features 7, 8 and 13)
    // -----------------------------------------------------------------------

    public function scopeForPeriod(Builder $query, string $period): Builder
    {
        return $query->where('period', $period);
    }

    public function scopeForDriver(Builder $query, string $driverId): Builder
    {
        return $query->where('driver_id', $driverId);
    }

    public function scopeWithWarning(Builder $query): Builder
    {
        return $query->where('dispatch_warning', true);
    }

    /** Managers see every scorecard, drivers only their own, everyone else none. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (FuelLog::managesFleet($user)) {
            return $query;
        }

        $driver = FuelLog::driverProfileFor($user);

        return $driver
            ? $query->where('driver_id', (string) $driver->getKey())
            : $query->whereNull('_id'); // every document has an _id, so this matches nothing
    }

    // -----------------------------------------------------------------------
    // Display helpers
    // -----------------------------------------------------------------------

    public function getPeriodLabelAttribute(): string
    {
        return self::isValidPeriod($this->period)
            ? self::periodStart($this->period)->format('M Y')
            : (string) $this->period;
    }

    public function getGradeBadgeAttribute(): string
    {
        return self::gradeBadge((string) $this->grade);
    }

    public static function gradeBadge(string $grade): string
    {
        return match ($grade) {
            'A'     => 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-300',
            'B'     => 'bg-sky-100 text-sky-800 ring-1 ring-sky-300',
            'C'     => 'bg-amber-100 text-amber-800 ring-1 ring-amber-300',
            'D'     => 'bg-orange-100 text-orange-800 ring-1 ring-orange-300',
            default => 'bg-red-100 text-red-800 ring-1 ring-red-300',
        };
    }

    /** Tailwind background class for a 0–100 score bar. */
    public static function scoreBarColor(float $score): string
    {
        return match (true) {
            $score >= 90 => 'bg-emerald-500',
            $score >= 80 => 'bg-sky-500',
            $score >= 70 => 'bg-amber-500',
            $score >= 60 => 'bg-orange-500',
            default      => 'bg-red-500',
        };
    }

    public function metric(string $key, float|int $default = 0): float|int
    {
        return $this->metrics[$key] ?? $default;
    }

    /** A driver with no delivered trips, telematics events or incidents has nothing to be rated on. */
    public function isRated(): bool
    {
        return $this->metric('total_trips') + $this->metric('speeding_events')
            + $this->metric('harsh_braking_events') + $this->metric('incident_count') > 0;
    }

    public function component(string $key): float
    {
        return (float) ($this->component_scores[$key] ?? 0.0);
    }
}
