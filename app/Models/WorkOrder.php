<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — WorkOrder Model
 *
 * Represents a maintenance / repair work order issued for a vehicle.
 *
 * @property string        $_id
 * @property string        $vehicle_id
 * @property string        $vendor_id          Reference to vendors collection
 * @property string        $requested_by       actor_id (user _id)
 * @property string        $approved_by        actor_id (user _id)
 * @property string        $scope              Preventive | Corrective | Emergency
 * @property string        $description        Human-readable description of work
 * @property array         $parts_consumed     [{ part_name, qty, unit_cost }]
 * @property float         $labor_cost
 * @property float         $cost               Total cost (parts + labor)
 * @property string        $status             Pending Approval | Approved | In Progress | Completed | Rejected
 * @property \Carbon\Carbon $scheduled_date
 * @property \Carbon\Carbon $completed_date
 * @property float         $odometer_at_service
 * @property string        $invoice_reference
 * @property array         $attachments        [{ name, url, uploaded_at }]
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class WorkOrder extends Model
{
    use HasFactory, SoftDeletes;

    protected $collection = 'work_orders';
    protected $connection = 'mongodb';

    public const SCOPE_PREVENTIVE = 'Preventive';
    public const SCOPE_CORRECTIVE = 'Corrective';
    public const SCOPE_EMERGENCY  = 'Emergency';

    public const SCOPES = [
        self::SCOPE_PREVENTIVE,
        self::SCOPE_CORRECTIVE,
        self::SCOPE_EMERGENCY,
    ];

    public const STATUS_PENDING_APPROVAL = 'Pending Approval';
    public const STATUS_APPROVED         = 'Approved';
    public const STATUS_IN_PROGRESS      = 'In Progress';
    public const STATUS_COMPLETED        = 'Completed';
    public const STATUS_REJECTED         = 'Rejected';

    public const STATUSES = [
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'vehicle_id',
        'vendor_id',
        'requested_by',
        'approved_by',
        'scope',
        'description',
        'parts_consumed',
        'labor_cost',
        'cost',
        'status',
        'scheduled_date',
        'completed_date',
        'odometer_at_service',
        'invoice_reference',
        'attachments',
        'notes',
    ];

    protected $casts = [
        'parts_consumed'      => 'array',
        'attachments'         => 'array',
        'labor_cost'          => 'float',
        'cost'                => 'float',
        'odometer_at_service' => 'float',
        'scheduled_date'      => 'datetime',
        'completed_date'      => 'datetime',
        'deleted_at'          => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopePending(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_PENDING_APPROVAL);
    }

    public function scopeOpen(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereIn('status', [
            self::STATUS_APPROVED,
            self::STATUS_IN_PROGRESS,
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Calculate total parts cost from parts_consumed array.
     */
    public function partsCost(): float
    {
        return collect($this->parts_consumed ?? [])->sum(function ($part) {
            return (float) ($part['qty'] ?? 0) * (float) ($part['unit_cost'] ?? 0);
        });
    }

    /**
     * Re-compute and persist the total cost field.
     */
    public function recalculateCost(): void
    {
        $this->cost = $this->partsCost() + (float) ($this->labor_cost ?? 0);
        $this->save();
    }
}

