<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FuelLog extends Model
{
    use HasFactory;

    protected $collection = 'fuel_logs';
    protected $connection = 'mongodb';

    protected $fillable = [
        'vehicle_id',
        'driver_id',
        'litres_filled',
        'cost_per_litre',
        'total_cost',
        'odometer_km',
        'fuel_station',
        'payment_method',
        'receipt_reference',
        'filled_at',
        'notes',
    ];

    protected $casts = [
        'litres_filled'  => 'float',
        'cost_per_litre' => 'float',
        'total_cost'     => 'float',
        'odometer_km'    => 'float',
        'filled_at'      => 'datetime',
    ];

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}

