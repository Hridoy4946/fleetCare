<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Tire extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'tires';

    public const POSITIONS = ['Front Left', 'Front Right', 'Rear Left', 'Rear Right', 'Spare'];
    public const STATUS_IN_STOCK = 'In Stock';
    public const STATUS_INSTALLED = 'Installed';
    public const STATUS_RETIRED = 'Retired';

    protected $fillable = ['serial_number', 'brand', 'size', 'purchase_cost', 'purchase_date', 'status', 'vehicle_id', 'position', 'installed_at', 'installed_odometer_km', 'current_tread_mm', 'min_tread_mm', 'replacement_required', 'rotation_history', 'tread_history', 'retired_at', 'notes'];
    protected $casts = [
        'purchase_cost' => 'float', 'purchase_date' => 'date', 'installed_at' => 'datetime', 'retired_at' => 'datetime',
        'installed_odometer_km' => 'float', 'current_tread_mm' => 'float', 'min_tread_mm' => 'float', 'replacement_required' => 'boolean',
        'rotation_history' => 'array', 'tread_history' => 'array',
    ];

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function needsReplacement(): bool
    {
        return $this->current_tread_mm !== null && (float) $this->current_tread_mm < (float) $this->min_tread_mm;
    }
}
