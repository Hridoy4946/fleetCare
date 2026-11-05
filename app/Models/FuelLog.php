<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — FuelLog Model
 *
 * Records each fuel refilling event for a vehicle.
 *
 * @property string        $_id
 * @property string        $vehicle_id
 * @property string        $driver_id
 * @property float         $litres_filled
 * @property float         $cost_per_litre
 * @property float         $total_cost
 * @property float         $odometer_km       Reading at time of fill
 * @property string        $fuel_station
 * @property string        $payment_method    Cash | Card | Fleet Card
 * @property string        $receipt_reference
 * @property \Carbon\Carbon $filled_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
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

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }
}

