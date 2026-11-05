<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — Driver Model
 *
 * Represents an operator / driver linked to a system user account.
 *
 * @property string        $_id
 * @property string        $user_id               Reference to users collection
 * @property string        $employee_id
 * @property string        $NID                   National ID number
 * @property string        $license_number
 * @property string        $license_class          A | B | C | D
 * @property \Carbon\Carbon $license_expiry
 * @property \Carbon\Carbon $medical_clearance_expiry
 * @property string        $blood_group
 * @property string        $contact_phone
 * @property string        $emergency_contact_name
 * @property string        $emergency_contact_phone
 * @property string        $status                Active | Suspended | On Leave | Retired
 * @property array         $documents
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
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
        'documents',   // array of { type, url, uploaded_at }
        'notes',
    ];

    protected $casts = [
        'license_expiry'           => 'datetime',
        'medical_clearance_expiry' => 'datetime',
        'documents'                => 'array',
        'deleted_at'               => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    /**
     * The system user account this driver profile belongs to.
     */
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * All trips driven by this driver.
     */
    public function trips(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Trip::class, 'driver_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    public function isLicenseExpired(): bool
    {
        return $this->license_expiry !== null && $this->license_expiry->isPast();
    }

    public function isMedicalClearanceExpired(): bool
    {
        return $this->medical_clearance_expiry !== null
            && $this->medical_clearance_expiry->isPast();
    }

    /**
     * Returns true when driver is eligible to be dispatched.
     */
    public function isEligible(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && ! $this->isLicenseExpired()
            && ! $this->isMedicalClearanceExpired();
    }
}

