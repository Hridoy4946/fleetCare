<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — Trip Model
 *
 * Represents a single dispatched journey (planned or completed).
 *
 * @property string        $_id
 * @property string        $vehicle_id
 * @property string        $driver_id
 * @property string        $status          Scheduled | In Progress | Completed | Cancelled
 * @property array         $route_details   { origin, destination, waypoints[], distance_km }
 * @property \Carbon\Carbon $scheduled_end_time
 * @property \Carbon\Carbon $scheduled_time
 * @property \Carbon\Carbon $actual_start_time
 * @property \Carbon\Carbon $actual_end_time
 * @property float         $start_odometer_km
 * @property float         $end_odometer_km
 * @property array         $cost_components { fuel_cost, toll_cost, misc_cost, total }
 * @property string        $purpose
 * @property string        $authorized_by    actor_id of approver
 * @property array         $telematics_log   array of { ts, lat, lng, speed_kmh, fuel_l }
 * @property string        $cancellation_reason
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Trip extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'trips';
    protected $connection = 'mongodb';

    public const STATUS_SCHEDULED   = 'Scheduled';
    public const STATUS_IN_PROGRESS = 'In Progress';
    public const STATUS_COMPLETED   = 'Completed';
    public const STATUS_CANCELLED   = 'Cancelled';

    public const STATUSES = [
        self::STATUS_SCHEDULED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'vehicle_id',
        'client_booking_id',
        'driver_id',
        'status',
        'route_details',
        'scheduled_time',
        'scheduled_end_time',
        'actual_start_time',
        'actual_end_time',
        'start_odometer_km',
        'end_odometer_km',
        'cost_components',
        'purpose',
        'authorized_by',
        'telematics_log',
        'waybill',
        'cancellation_reason',
        'notes',
    ];

    protected $casts = [
        'scheduled_time'    => 'datetime',
        'scheduled_end_time' => 'datetime',
        'actual_start_time' => 'datetime',
        'actual_end_time'   => 'datetime',
        'start_odometer_km' => 'float',
        'end_odometer_km'   => 'float',
        'route_details'     => 'array',
        'cost_components'   => 'array',
        'telematics_log'    => 'array',
        'waybill'           => 'array',
        'deleted_at'        => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function clientBooking(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ClientBooking::class, 'client_booking_id');
    }

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereIn('status', [self::STATUS_SCHEDULED, self::STATUS_IN_PROGRESS]);
    }

    public function scopeCompleted(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    // -----------------------------------------------------------------------
    // Computed helpers
    // -----------------------------------------------------------------------

    /**
     * Distance driven in km (available after trip completion).
     */
    public function distanceDrivenKm(): ?float
    {
        if ($this->start_odometer_km && $this->end_odometer_km) {
            return $this->end_odometer_km - $this->start_odometer_km;
        }
        return null;
    }

    /**
     * Total trip cost from cost_components.
     */
    public function totalCost(): float
    {
        $components = $this->cost_components ?? [];
        return (float) ($components['total'] ?? 0.0);
    }

    /**
     * Cost per km — returns null when trip not yet completed.
     */
    public function costPerKm(): ?float
    {
        $distance = $this->distanceDrivenKm();
        if ($distance && $distance > 0) {
            return $this->totalCost() / $distance;
        }
        return null;
    }
}
