<?php

namespace App\Models;

use App\Services\TripCostService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\Laravel\Eloquent\Model;

/**
 * FleetCare — FuelLog Model (Feature 7: fuel consumption ledger)
 *
 * One document per refuel. Efficiency is measured with the full-tank method:
 * the litres added at this fill cover the distance driven since the previous
 * fill of the same vehicle.
 *
 * @property string              $_id
 * @property string              $vehicle_id
 * @property string              $driver_id
 * @property string|null         $trip_id
 * @property float               $liters
 * @property float               $cost                   Total paid for this fill (BDT)
 * @property float               $odometer               Reading at this fill (km)
 * @property float|null          $prev_odometer          Reading at the previous fill (km)
 * @property float|null          $distance_delta         odometer - prev_odometer
 * @property float|null          $efficiency_km_per_l    distance_delta / liters
 * @property float|null          $moving_avg_efficiency  Mean km/L of the previous N fills
 * @property float|null          $deviation_percent      |efficiency - moving avg| / moving avg × 100
 * @property bool                $is_anomaly
 * @property string|null         $anomaly_reason
 * @property float               $tolerance_used         Tolerance (%) applied when evaluated
 * @property \Carbon\Carbon      $logged_at
 * @property \Carbon\Carbon|null $audited_at             When efficiency metrics were last computed
 * @property string|null         $recorded_by            users._id of whoever submitted the log
 * @property string|null         $fuel_station
 * @property string|null         $receipt_reference
 * @property string|null         $notes
 */
class FuelLog extends Model
{
    use HasFactory;

    protected $connection = 'mongodb';

    protected $collection = 'fuel_logs';

    /**
     * Field names used by the original base template (still written by the
     * shared DatabaseSeeder). They are accepted on input and converted to the
     * Feature 7 schema before saving; see normalizeLegacyAttributes().
     */
    public const LEGACY_FIELDS = ['litres_filled', 'cost_per_litre', 'total_cost', 'odometer_km', 'filled_at'];

    protected $fillable = [
        'vehicle_id',
        'driver_id',
        'trip_id',
        'liters',
        'cost',
        'odometer',
        'prev_odometer',
        'distance_delta',
        'efficiency_km_per_l',
        'moving_avg_efficiency',
        'deviation_percent',
        'is_anomaly',
        'anomaly_reason',
        'tolerance_used',
        'logged_at',
        'audited_at',
        'recorded_by',
        'fuel_station',
        'receipt_reference',
        'payment_method',
        'notes',
        // Legacy input only, never persisted.
        'litres_filled',
        'cost_per_litre',
        'total_cost',
        'odometer_km',
        'filled_at',
    ];

    protected $casts = [
        'liters'                => 'float',
        'cost'                  => 'float',
        'odometer'              => 'float',
        'prev_odometer'         => 'float',
        'distance_delta'        => 'float',
        'efficiency_km_per_l'   => 'float',
        'moving_avg_efficiency' => 'float',
        'deviation_percent'     => 'float',
        'is_anomaly'            => 'boolean',
        'tolerance_used'        => 'float',
        'logged_at'             => 'datetime',
        'audited_at'            => 'datetime',
    ];

    protected $attributes = [
        'is_anomaly' => false,
    ];

    protected static function booted(): void
    {
        static::saving(fn (FuelLog $log) => $log->normalizeLegacyAttributes());

        // Feature 8: keep the linked trip's cost_components in step with fuel spend.
        static::saved(function (FuelLog $log) {
            if (! $log->wasRecentlyCreated && ! $log->wasChanged(['trip_id', 'cost'])) {
                return;
            }

            $costs = app(TripCostService::class);
            $costs->recalculateTripOperatingCost($log->trip_id);

            if ($log->wasChanged('trip_id') && $log->getOriginal('trip_id')) {
                $costs->recalculateTripOperatingCost($log->getOriginal('trip_id'));
            }
        });

        static::deleted(fn (FuelLog $log) => app(TripCostService::class)->recalculateTripOperatingCost($log->trip_id));
    }

    // -----------------------------------------------------------------------
    // Relationships (read-only lookups into teammate collections)
    // -----------------------------------------------------------------------

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeAnomalies(Builder $query): Builder
    {
        return $query->where('is_anomaly', true);
    }

    public function scopeForVehicle(Builder $query, string $vehicleId): Builder
    {
        return $query->where('vehicle_id', $vehicleId);
    }

    /** Logs whose efficiency metrics have never been computed. */
    public function scopeUnaudited(Builder $query): Builder
    {
        return $query->whereNull('audited_at');
    }

    /**
     * Restrict to what $user may see: managers see every log, drivers only
     * their own, everyone else nothing.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (static::managesFleet($user)) {
            return $query;
        }

        $driver = static::driverProfileFor($user);

        return $driver
            ? $query->where('driver_id', (string) $driver->getKey())
            : $query->whereNull('_id'); // every document has an _id, so this matches nothing
    }

    // -----------------------------------------------------------------------
    // Access helpers (role groups live in config/motiur.php)
    // -----------------------------------------------------------------------

    public static function managesFleet(?User $user): bool
    {
        return in_array($user?->role, config('motiur.roles.fleet_manager', []), true);
    }

    public static function isCompanyDriver(?User $user): bool
    {
        return in_array($user?->role, config('motiur.roles.company_driver', []), true);
    }

    /** The drivers-collection profile linked to a driver login, if any. */
    public static function driverProfileFor(?User $user): ?Driver
    {
        if (! static::isCompanyDriver($user)) {
            return null;
        }

        return Driver::query()->where('user_id', (string) $user->getKey())->first();
    }

    // -----------------------------------------------------------------------
    // Derived values
    // -----------------------------------------------------------------------

    public function getPricePerLiterAttribute(): ?float
    {
        return $this->liters > 0 ? round($this->cost / $this->liters, 2) : null;
    }

    /** "low" when efficiency fell below the moving average, "high" when above. */
    public function getAnomalyDirectionAttribute(): ?string
    {
        if (! $this->is_anomaly || $this->efficiency_km_per_l === null || $this->moving_avg_efficiency === null) {
            return null;
        }

        return $this->efficiency_km_per_l < $this->moving_avg_efficiency ? 'low' : 'high';
    }

    // -----------------------------------------------------------------------
    // Legacy schema bridge
    // -----------------------------------------------------------------------

    /**
     * Copy base-template fields (litres_filled, total_cost, odometer_km,
     * filled_at) into the Feature 7 fields and drop them, so documents created
     * by older code end up in the same shape. Logs converted this way have no
     * audited_at, so fleet:check-fuel-anomalies computes their metrics.
     */
    public function normalizeLegacyAttributes(): static
    {
        $legacy = array_intersect_key($this->attributes, array_flip(self::LEGACY_FIELDS));

        if ($legacy === []) {
            return $this;
        }

        if (! isset($this->attributes['liters']) && isset($legacy['litres_filled'])) {
            $this->attributes['liters'] = (float) $legacy['litres_filled'];
        }

        if (! isset($this->attributes['cost'])) {
            if (isset($legacy['total_cost'])) {
                $this->attributes['cost'] = (float) $legacy['total_cost'];
            } elseif (isset($legacy['litres_filled'], $legacy['cost_per_litre'])) {
                $this->attributes['cost'] = round((float) $legacy['litres_filled'] * (float) $legacy['cost_per_litre'], 2);
            }
        }

        if (! isset($this->attributes['odometer']) && isset($legacy['odometer_km'])) {
            $this->attributes['odometer'] = (float) $legacy['odometer_km'];
        }

        if (! isset($this->attributes['logged_at']) && isset($legacy['filled_at'])) {
            // setAttribute converts Carbon, strings and UTCDateTime alike.
            $this->setAttribute('logged_at', $legacy['filled_at']);
        }

        foreach (array_keys($legacy) as $field) {
            unset($this->attributes[$field]);
        }

        return $this;
    }
}
