<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use MongoDB\Laravel\Eloquent\Model;

/** An internal client's booking request. Trip assignment is handled separately. */
class ClientBooking extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'client_bookings';

    public const STATUS_PENDING = 'Pending';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_REJECTED = 'Rejected';
    public const STATUS_ASSIGNED = 'Assigned';
    public const STATUS_CANCELLED = 'Cancelled';
    public const STATUSES = [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_ASSIGNED, self::STATUS_CANCELLED];

    protected $fillable = [
        'client_id', 'department', 'pickup_location', 'dropoff_location', 'load_size',
        'passenger_count', 'requested_start', 'requested_end', 'purpose',
        'special_instructions', 'contact_phone', 'status', 'trip_id',
        'reviewed_by', 'reviewed_at', 'rejection_reason', 'status_history',
    ];

    protected $casts = [
        'requested_start' => 'datetime', 'requested_end' => 'datetime',
        'reviewed_at' => 'datetime', 'passenger_count' => 'integer',
        'status_history' => 'array',
    ];

    public function client(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function trip(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    public function scopeOwnedBy(Builder $query, string $userId): Builder
    {
        return $query->where('client_id', $userId);
    }

    /** Tracking always reflects the live Trip status, never a duplicated status field. */
    public function trackingStatus(?Trip $trip = null): string
    {
        return self::trackingStatusFor((string)$this->status, $trip?->status);
    }

    public static function trackingStatusFor(string $bookingStatus, ?string $tripStatus): string
    {
        if ($bookingStatus === self::STATUS_REJECTED) return 'Rejected';
        if ($bookingStatus === self::STATUS_CANCELLED) return 'Cancelled';
        if ($bookingStatus !== self::STATUS_ASSIGNED) return 'Awaiting Assignment';

        return match ($tripStatus) {
            Trip::STATUS_SCHEDULED => 'Scheduled',
            Trip::STATUS_IN_PROGRESS => 'In Transit',
            Trip::STATUS_COMPLETED => 'Delivered',
            Trip::STATUS_CANCELLED => 'Failed',
            default => 'Assignment Unavailable',
        };
    }
}
