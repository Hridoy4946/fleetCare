<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class WorkOrder extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'work_orders';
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
    public const STATUS_ASSIGNED = 'Assigned to Vendor';
    public const STATUS_IN_PROGRESS      = 'In Progress';
    public const STATUS_COMPLETED        = 'Completed';
    public const STATUS_CLOSED = 'Closed';
    public const STATUS_REJECTED         = 'Rejected';

    public const STATUSES = [
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CLOSED,
        self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'estimated_cost',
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
        'estimated_cost' => 'float',
        'closed_at' => 'datetime',
        'cost_posted_at' => 'datetime',
        'parts_consumed'      => 'array',
        'attachments'         => 'array',
        'labor_cost'          => 'float',
        'cost'                => 'float',
        'odometer_at_service' => 'float',
        'scheduled_date'      => 'datetime',
        'completed_date'      => 'datetime',
        'deleted_at'          => 'datetime',
    ];

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function recalculateCost(): void
    {
        $partsTotal = collect($this->parts_consumed ?? [])->sum(function ($p) {
            return (float) ($p['qty'] ?? 0) * (float) ($p['unit_cost'] ?? 0);
        });
        $this->cost = $partsTotal + (float) ($this->labor_cost ?? 0);
        $this->save();
    }
}

