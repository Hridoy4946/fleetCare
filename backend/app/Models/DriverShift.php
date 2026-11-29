<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class DriverShift extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'driver_shifts';

    public const DUTY = 'Duty';
    public const REST = 'Rest';

    protected $fillable = [
        'driver_id', 'type', 'starts_at', 'ends_at', 'notes', 'scheduled_by',
        'checked_in_at', 'checked_out_at', 'overtime_minutes', 'cancelled_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'overtime_minutes' => 'integer',
    ];

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function getAttendanceStatusAttribute(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'Cancelled',
            $this->type === self::REST => 'Rest period',
            $this->checked_out_at !== null => 'Completed',
            $this->checked_in_at !== null => 'Checked in',
            $this->ends_at->lte(now()) => 'Missed',
            default => 'Scheduled',
        };
    }
}
