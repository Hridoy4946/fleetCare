<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Trip extends Model
{
    use HasFactory, SoftDeletes;

    protected $collection = 'trips';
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
        'driver_id',
        'status',
        'route_details',
        'scheduled_time',
        'actual_start_time',
        'actual_end_time',
        'start_odometer_km',
        'end_odometer_km',
        'cost_components',
        'purpose',
        'authorized_by',
        'telematics_log',
        'cancellation_reason',
        'notes',
    ];

    protected $casts = [
        'scheduled_time'    => 'datetime',
        'actual_start_time' => 'datetime',
        'actual_end_time'   => 'datetime',
        'start_odometer_km' => 'float',
        'end_odometer_km'   => 'float',
        'route_details'     => 'array',
        'cost_components'   => 'array',
        'telematics_log'    => 'array',
        'deleted_at'        => 'datetime',
    ];

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', [self::STATUS_SCHEDULED, self::STATUS_IN_PROGRESS]);
    }

    public function distanceDrivenKm(): ?float
    {
        if ($this->start_odometer_km && $this->end_odometer_km) {
            return $this->end_odometer_km - $this->start_odometer_km;
        }
        return null;
    }

    public function totalCost(): float
    {
        return (float) ($this->cost_components['total'] ?? 0.0);
    }
}

