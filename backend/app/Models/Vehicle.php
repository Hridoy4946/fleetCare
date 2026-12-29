<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;

/**
 * FleetCare — Vehicle Model (MongoDB Eloquent)
 *
 * Feature 1: Fleet Vehicle Lifecycle & Registration Management
 *
 * @property string        $_id
 * @property string        $plate_number
 * @property string        $engine_number
 * @property string        $chassis_number
 * @property string        $make
 * @property string        $model
 * @property int           $year
 * @property string        $vehicle_type      Sedan | SUV | Truck | Van | Pickup | Minibus | Motorcycle
 * @property string        $department        Logistics | Operations | Executive | Sales | Maintenance
 * @property string        $lifecycle_state   Active | In Maintenance | Retired
 * @property array         $lifecycle_history Array of state transition audit objects
 * @property string        $fuel_type         Petrol | Octane | Diesel | CNG | Electric | Hybrid
 * @property float         $odometer_km
 * @property float         $fuel_capacity_l
 * @property \Carbon\Carbon $insurance_expiry
 * @property \Carbon\Carbon $registration_expiry
 * @property float         $last_service_km
 * @property float         $next_service_km
 * @property string        $status_notes
 * @property \Carbon\Carbon $acquisition_date
 *
 * Maintenance fields used by Features 10, 11 and 12 (work orders, service
 * thresholds, tire costs):
 * @property float         $service_interval_km
 * @property int           $service_interval_days
 * @property \Carbon\Carbon $last_service_at
 * @property \Carbon\Carbon $next_service_at
 * @property float         $total_maintenance_cost
 * @property float         $total_tire_cost
 */
class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'vehicles';
    protected $connection = 'mongodb';

    // Lifecycle States
    public const LIFECYCLE_ACTIVE         = 'Active';
    public const LIFECYCLE_IN_MAINTENANCE = 'In Maintenance';
    public const LIFECYCLE_RETIRED        = 'Retired';

    public const LIFECYCLE_STATES = [
        self::LIFECYCLE_ACTIVE,
        self::LIFECYCLE_IN_MAINTENANCE,
        self::LIFECYCLE_RETIRED,
    ];

    public const FUEL_TYPES = [
        'Petrol',
        'Octane',
        'Diesel',
        'CNG',
        'Electric',
        'Hybrid',
    ];

    public const VEHICLE_TYPES = [
        'Sedan',
        'SUV',
        'Truck',
        'Van',
        'Pickup',
        'Minibus',
        'Motorcycle',
    ];

    public const DEPARTMENTS = [
        'Logistics & Transport',
        'Operations',
        'Executive Management',
        'Sales & Marketing',
        'Engineering & Maintenance',
        'Field Support',
    ];

    protected $fillable = [
        'plate_number',
        'engine_number',
        'chassis_number',
        'make',
        'model',
        'year',
        'vehicle_type',
        'department',
        'lifecycle_state',
        'lifecycle_history',
        'fuel_type',
        'odometer_km',
        'fuel_capacity_l',
        'insurance_expiry',
        'registration_expiry',
        'last_service_km',
        'next_service_km',
        'telematics_device_id',
        'acquisition_date',
        'status_notes',
        'notes',
        // Features 10-12: service schedule and posted maintenance/tire costs
        'service_interval_km',
        'service_interval_days',
        'last_service_at',
        'next_service_at',
        'last_service_date',
        'next_service_date',
        'total_maintenance_cost',
        'total_tire_cost',
        'maintenance_cost_total',
        'documents',
    ];

    protected $casts = [
        'year'                => 'integer',
        'odometer_km'         => 'float',
        'fuel_capacity_l'     => 'float',
        'last_service_km'     => 'float',
        'next_service_km'     => 'float',
        'insurance_expiry'    => 'datetime',
        'registration_expiry' => 'datetime',
        'acquisition_date'    => 'datetime',
        'lifecycle_history'   => 'array',
        'deleted_at'          => 'datetime',
        // Features 10-12
        'service_interval_km'    => 'float',
        'service_interval_days'  => 'integer',
        'last_service_at'        => 'datetime',
        'next_service_at'        => 'datetime',
        'last_service_date'      => 'datetime',
        'next_service_date'      => 'datetime',
        'total_maintenance_cost' => 'float',
        'total_tire_cost'        => 'float',
        'maintenance_cost_total' => 'float',
        'documents'              => 'array',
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

    public function insurancePolicies(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InsurancePolicy::class, 'vehicle_id');
    }

    // -----------------------------------------------------------------------
    // Lifecycle Management (Feature 1 Requirement)
    // -----------------------------------------------------------------------

    /**
     * Transition vehicle lifecycle state with validation, history logging, and audit tracking.
     */
    public function transitionTo(string $newState, string $reason, ?User $actor = null): bool
    {
        if (! in_array($newState, self::LIFECYCLE_STATES, true)) {
            throw new \InvalidArgumentException("Invalid lifecycle state [{$newState}].");
        }

        if ($this->lifecycle_state === $newState) {
            return true;
        }

        $oldState = $this->lifecycle_state ?? 'Unregistered';
        $actor = $actor ?? auth()->user();

        $historyEntry = [
            'from_state'      => $oldState,
            'to_state'        => $newState,
            'reason'          => trim($reason),
            'changed_by_id'   => optional($actor)->getKey(),
            'changed_by_name' => optional($actor)->name ?? 'System',
            'timestamp'       => now()->toIso8601String(),
        ];

        $currentHistory = $this->lifecycle_history ?? [];
        $currentHistory[] = $historyEntry;

        $this->lifecycle_state = $newState;
        $this->lifecycle_history = $currentHistory;
        $this->status_notes = $reason;

        $saved = $this->save();

        if ($saved && class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'vehicle.lifecycle_changed',
                entity: 'Vehicle',
                entityId: (string) $this->getKey(),
                before: ['lifecycle_state' => $oldState],
                after: ['lifecycle_state' => $newState, 'reason' => $reason],
                actor: $actor
            );
        }

        return $saved;
    }

    /**
     * Validation rule: vehicle CANNOT be dispatched while In Maintenance or Retired.
     */
    public function isDispatchable(): bool
    {
        return $this->lifecycle_state === self::LIFECYCLE_ACTIVE
            && ! $this->isInsuranceExpired();
    }

    public function isInsuranceExpired(): bool
    {
        return $this->insurance_expiry !== null && $this->insurance_expiry->isPast();
    }

    public function isRegistrationExpired(): bool
    {
        return $this->registration_expiry !== null && $this->registration_expiry->isPast();
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('lifecycle_state', self::LIFECYCLE_ACTIVE);
    }

    public function scopeInMaintenance($query)
    {
        return $query->where('lifecycle_state', self::LIFECYCLE_IN_MAINTENANCE);
    }

    /** Vehicles the registry lists: the current fleet plus retired ones, which are soft-deleted. */
    public function scopeInRegistry($query)
    {
        return $query->withTrashed()->where(function ($q) {
            $q->whereNull('deleted_at')->orWhere('lifecycle_state', self::LIFECYCLE_RETIRED);
        });
    }

    public function scopeRetired($query)
    {
        return $query->where('lifecycle_state', self::LIFECYCLE_RETIRED);
    }

    public function scopeDepartment($query, string $department)
    {
        return $query->where('department', $department);
    }

    /**
     * Scope: vehicles due for service (odometer >= next_service_km). Feature 11.
     */
    public function scopeDueForService($query)
    {
        return $query->whereColumn('odometer_km', '>=', 'next_service_km');
    }
}
