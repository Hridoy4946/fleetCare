<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — Vehicle Model
 *
 * Represents a physical fleet vehicle tracked in the system.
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
 * @property array         $documents         Array of document metadata objects
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property \Carbon\Carbon $deleted_at
 */
class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    /** MongoDB collection name */
    protected $table = 'vehicles';

    /** MongoDB connection */
    protected $connection = 'mongodb';

    /**
     * Lifecycle states allowed for a vehicle.
     */
    public const LIFECYCLE_ACTIVE         = 'Active';
    public const LIFECYCLE_IN_MAINTENANCE = 'In Maintenance';
    public const LIFECYCLE_RETIRED        = 'Retired';

    public const LIFECYCLE_STATES = [
        self::LIFECYCLE_ACTIVE,
        self::LIFECYCLE_IN_MAINTENANCE,
        self::LIFECYCLE_RETIRED,
    ];

    /**
     * Fuel types supported.
     */
    public const FUEL_TYPES = ['Petrol', 'Diesel', 'CNG', 'Electric'];

    /**
     * Mass-assignable attributes.
     *
     * @var array<string>
     */
    protected $fillable = [
        'last_service_at', 'next_service_at', 'total_maintenance_cost', 'total_tire_cost',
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
        'service_interval_km',
        'service_interval_days',
        'last_service_date',
        'next_service_date',
        'maintenance_cost_total',
        'next_service_km',
        'documents',         // array of { type, url, uploaded_at }
        'telematics_device_id',
        'notes',
    ];

    /**
     * Attribute type casts.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'last_service_at'=>'datetime', 'next_service_at'=>'datetime',
        'total_maintenance_cost'=>'float', 'total_tire_cost'=>'float',
        'year'                => 'integer',
        'odometer_km'         => 'float',
        'fuel_capacity_l'     => 'float',
        'last_service_km'     => 'float',
        'next_service_km'     => 'float',
        'service_interval_km' => 'float',
        'service_interval_days' => 'integer',
        'last_service_date'  => 'datetime',
        'next_service_date'  => 'datetime',
        'maintenance_cost_total' => 'float',
        'insurance_expiry'    => 'datetime',
        'registration_expiry' => 'datetime',
        'documents'           => 'array',
        'deleted_at'          => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    /**
     * All trips completed / ongoing for this vehicle.
     */
    public function trips(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Trip::class, 'vehicle_id');
    }

    /**
     * All work orders (maintenance) raised against this vehicle.
     */
    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class, 'vehicle_id');
    }

    /**
     * Fuel log entries for this vehicle.
     */
    public function fuelLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FuelLog::class, 'vehicle_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    /**
     * Scope: active vehicles only.
     */
    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('lifecycle_state', self::LIFECYCLE_ACTIVE);
    }

    /**
     * Scope: vehicles due for service (odometer >= next_service_km).
     */
    public function scopeDueForService(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereColumn('odometer_km', '>=', 'next_service_km');
    }

    // -----------------------------------------------------------------------
    // Accessors / Helpers
    // -----------------------------------------------------------------------

    /**
     * Returns true if vehicle insurance has expired.
     */
    public function isInsuranceExpired(): bool
    {
        return $this->insurance_expiry !== null && $this->insurance_expiry->isPast();
    }

    /**
     * Returns true if vehicle can logically be dispatched.
     */
    public function isDispatchable(): bool
    {
        return $this->lifecycle_state === self::LIFECYCLE_ACTIVE
            && ! $this->isInsuranceExpired();
    }
}
