<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — Vehicle Model (MongoDB Eloquent)
 *
 * @property string        $_id
 * @property string        $plate_number
 * @property string        $engine_number
 * @property string        $chassis_number
 * @property string        $make
 * @property string        $model
 * @property int           $year
 * @property string        $department
 * @property string        $lifecycle_state   Active | In Maintenance | Retired
 * @property string        $fuel_type         Petrol | Diesel | CNG | Electric
 * @property float         $odometer_km
 * @property float         $fuel_capacity_l
 * @property \Carbon\Carbon $insurance_expiry
 * @property \Carbon\Carbon $registration_expiry
 * @property float         $last_service_km
 * @property float         $next_service_km
 * @property array         $documents
 */
class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    protected $collection = 'vehicles';
    protected $connection = 'mongodb';

    public const LIFECYCLE_ACTIVE         = 'Active';
    public const LIFECYCLE_IN_MAINTENANCE = 'In Maintenance';
    public const LIFECYCLE_RETIRED        = 'Retired';

    public const LIFECYCLE_STATES = [
        self::LIFECYCLE_ACTIVE,
        self::LIFECYCLE_IN_MAINTENANCE,
        self::LIFECYCLE_RETIRED,
    ];

    public const FUEL_TYPES = ['Petrol', 'Diesel', 'CNG', 'Electric'];

    protected $fillable = [
        'plate_number',
        'engine_number',
        'chassis_number',
        'make',
        'model',
        'year',
        'department',
        'lifecycle_state',
        'fuel_type',
        'odometer_km',
        'fuel_capacity_l',
        'insurance_expiry',
        'registration_expiry',
        'last_service_km',
        'next_service_km',
        'documents',
        'telematics_device_id',
        'notes',
    ];

    protected $casts = [
        'year'                => 'integer',
        'odometer_km'         => 'float',
        'fuel_capacity_l'     => 'float',
        'last_service_km'     => 'float',
        'next_service_km'     => 'float',
        'insurance_expiry'    => 'datetime',
        'registration_expiry' => 'datetime',
        'documents'           => 'array',
        'deleted_at'          => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function trips(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Trip::class, 'vehicle_id');
    }

    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class, 'vehicle_id');
    }

    public function fuelLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FuelLog::class, 'vehicle_id');
    }

    // -----------------------------------------------------------------------
    // Scopes & Domain Helpers
    // -----------------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('lifecycle_state', self::LIFECYCLE_ACTIVE);
    }

    public function isInsuranceExpired(): bool
    {
        return $this->insurance_expiry !== null && $this->insurance_expiry->isPast();
    }

    public function isDispatchable(): bool
    {
        return $this->lifecycle_state === self::LIFECYCLE_ACTIVE
            && ! $this->isInsuranceExpired();
    }
}

