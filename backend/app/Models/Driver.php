<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Driver extends Model
{
    use HasFactory, SoftDeletes;

    protected $collection = 'drivers';
    protected $connection = 'mongodb';

    public const STATUS_ACTIVE    = 'Active';
    public const STATUS_SUSPENDED = 'Suspended';
    public const STATUS_ON_LEAVE  = 'On Leave';
    public const STATUS_RETIRED   = 'Retired';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_SUSPENDED,
        self::STATUS_ON_LEAVE,
        self::STATUS_RETIRED,
    ];

    protected $fillable = [
        'user_id',
        'employee_id',
        'NID',
        'license_number',
        'license_class',
        'license_expiry',
        'medical_clearance_expiry',
        'blood_group',
        'contact_phone',
        'emergency_contact_name',
        'emergency_contact_phone',
        'status',
        'documents',
        'notes',
    ];

    protected $casts = [
        'license_expiry'           => 'datetime',
        'medical_clearance_expiry' => 'datetime',
        'documents'                => 'array',
        'deleted_at'               => 'datetime',
    ];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function trips(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Trip::class, 'driver_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isLicenseExpired(): bool
    {
        return $this->license_expiry !== null && $this->license_expiry->isPast();
    }

    public function isMedicalClearanceExpired(): bool
    {
        return $this->medical_clearance_expiry !== null && $this->medical_clearance_expiry->isPast();
    }

    public function isEligible(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && ! $this->isLicenseExpired()
            && ! $this->isMedicalClearanceExpired();
    }
}

