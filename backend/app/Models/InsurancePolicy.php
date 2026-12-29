<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;

/**
 * FleetCare — InsurancePolicy Model (MongoDB Eloquent)
 *
 * Feature 15: Insurance Policy & Expiry Notification Pipeline
 *
 * Covers vehicle compliance instruments: Insurance Policy, Fitness Certificate, and Tax Token.
 *
 * @property string        $_id
 * @property string        $vehicle_id
 * @property string        $policy_number
 * @property string        $policy_type       Insurance Policy | Fitness Certificate | Tax Token
 * @property string        $provider          Insurer or issuing authority (e.g. BRTA)
 * @property \Carbon\Carbon $issue_date
 * @property \Carbon\Carbon $expiry_date
 * @property float|null    $coverage_amount
 * @property float|null    $premium_amount
 * @property string        $status            Active | Expired | Renewed | Cancelled
 * @property array         $notified_windows  Reminder thresholds already dispatched (e.g. [30, 15, 7, 1, 'expired'])
 * @property \Carbon\Carbon|null $last_notified_at
 * @property string|null   $renewed_from_id
 * @property string|null   $notes
 * @property string|null   $created_by
 */
class InsurancePolicy extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'insurance_policies';
    protected $connection = 'mongodb';

    public const TYPE_INSURANCE = 'Insurance Policy';
    public const TYPE_FITNESS   = 'Fitness Certificate';
    public const TYPE_TAX_TOKEN = 'Tax Token';

    public const POLICY_TYPES = [
        self::TYPE_INSURANCE,
        self::TYPE_FITNESS,
        self::TYPE_TAX_TOKEN,
    ];

    public const STATUS_ACTIVE    = 'Active';
    public const STATUS_EXPIRED   = 'Expired';
    public const STATUS_RENEWED   = 'Renewed';
    public const STATUS_CANCELLED = 'Cancelled';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_EXPIRED,
        self::STATUS_RENEWED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'vehicle_id',
        'policy_number',
        'policy_type',
        'provider',
        'issue_date',
        'expiry_date',
        'coverage_amount',
        'premium_amount',
        'status',
        'notified_windows',
        'last_notified_at',
        'renewed_from_id',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'issue_date'       => 'datetime',
        'expiry_date'      => 'datetime',
        'last_notified_at' => 'datetime',
        'coverage_amount'  => 'float',
        'premium_amount'   => 'float',
        'notified_windows' => 'array',
        'deleted_at'       => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function renewedFrom(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeExpiringSoon(Builder $query, int $days = 30): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '>=', now()->startOfDay())
            ->where('expiry_date', '<=', now()->addDays($days)->endOfDay());
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', self::STATUS_EXPIRED)
              ->orWhere(function (Builder $sub) {
                  $sub->where('status', self::STATUS_ACTIVE)
                      ->whereNotNull('expiry_date')
                      ->where('expiry_date', '<', now()->startOfDay());
              });
        });
    }

    // -----------------------------------------------------------------------
    // Status & Expiry Helpers
    // -----------------------------------------------------------------------

    public function daysUntilExpiry(): ?int
    {
        if (! $this->expiry_date) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays(
            Carbon::parse($this->expiry_date)->startOfDay(),
            absolute: false
        );
    }

    public function isExpired(): bool
    {
        if ($this->status === self::STATUS_EXPIRED) {
            return true;
        }

        $days = $this->daysUntilExpiry();

        return $days !== null && $days < 0;
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        if ($this->status !== self::STATUS_ACTIVE || $this->isExpired()) {
            return false;
        }

        $remaining = $this->daysUntilExpiry();

        return $remaining !== null && $remaining >= 0 && $remaining <= $days;
    }

    public function getComputedStatusAttribute(): string
    {
        if (in_array($this->status, [self::STATUS_RENEWED, self::STATUS_CANCELLED], true)) {
            return $this->status;
        }

        if ($this->isExpired()) {
            return self::STATUS_EXPIRED;
        }

        if ($this->isExpiringSoon(30)) {
            return 'Expiring Soon';
        }

        return self::STATUS_ACTIVE;
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->computed_status) {
            self::STATUS_ACTIVE    => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'Expiring Soon'        => 'bg-amber-100 text-amber-800 border-amber-200',
            self::STATUS_EXPIRED   => 'bg-red-100 text-red-800 border-red-200',
            self::STATUS_RENEWED   => 'bg-sky-100 text-sky-800 border-sky-200',
            self::STATUS_CANCELLED => 'bg-slate-100 text-slate-700 border-slate-200',
            default                => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }
}
