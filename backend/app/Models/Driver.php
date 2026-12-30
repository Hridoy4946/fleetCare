<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;

/**
 * FleetCare — Driver Model (MongoDB Eloquent)
 *
 * Feature 2: Driver License & Compliance Document Vault
 *
 * @property string        $_id
 * @property string        $user_id
 * @property string        $employee_id
 * @property string        $first_name
 * @property string        $last_name
 * @property string        $NID
 * @property string        $contact_phone
 * @property string        $email
 * @property string        $blood_group
 * @property string        $emergency_contact_name
 * @property string        $emergency_contact_phone
 * @property string        $license_number
 * @property string        $license_class             Light | Medium | Heavy | Motorcycle
 * @property \Carbon\Carbon $license_expiry
 * @property \Carbon\Carbon $medical_clearance_expiry
 * @property string        $status                    Active | Suspended | On Leave | Retired
 * @property string        $notes
 */
class Driver extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'drivers';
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

    public const LICENSE_CLASSES = [
        'Light'      => 'Class C - Light Motor Vehicles (Cars, Vans, Pickups)',
        'Medium'     => 'Class B - Medium Transport Vehicles (Minibuses, Light Trucks)',
        'Heavy'      => 'Class A - Heavy Commercial Vehicles (Heavy Trucks, Prime Movers)',
        'Motorcycle' => 'Class D - Motorcycles & Dispatch Couriers',
    ];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    protected $fillable = [
        'user_id',
        'employee_id',
        'first_name',
        'last_name',
        'NID',
        'contact_phone',
        'email',
        'blood_group',
        'emergency_contact_name',
        'emergency_contact_phone',
        'license_number',
        'license_class',
        'license_expiry',
        'medical_clearance_expiry',
        'status',
        'notes',
    ];

    /** Connect a driver profile to an existing driver login that uses the same email. */
    protected static function booted(): void
    {
        static::saving(function (Driver $driver): void {
            if ($driver->user_id || ! $driver->email) {
                return;
            }
            $user = User::where('email', strtolower(trim($driver->email)))->where('role', User::ROLE_DRIVER)->first();
            if ($user && ! static::where('user_id', (string) $user->getKey())->exists()) {
                $driver->user_id = (string) $user->getKey();
            }
        });
    }

    protected $casts = [
        'license_expiry'           => 'datetime',
        'medical_clearance_expiry' => 'datetime',
        'deleted_at'               => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function trips(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Trip::class, 'driver_id');
    }

    /**
     * Feature 2: Compliance Document Vault
     */
    public function documents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DriverDocument::class, 'driver_id');
    }

    // -----------------------------------------------------------------------
    // Accessors
    // -----------------------------------------------------------------------

    public function getFullNameAttribute(): string
    {
        if ($this->first_name || $this->last_name) {
            return trim("{$this->first_name} {$this->last_name}");
        }

        return optional($this->user)->name ?? "Driver #{$this->employee_id}";
    }

    public function getNameAttribute(): string
    {
        return $this->full_name;
    }

    // -----------------------------------------------------------------------
    // Compliance & Eligibility Engine (Feature 2 Requirements)
    // -----------------------------------------------------------------------

    public function isLicenseExpired(): bool
    {
        return $this->license_expiry !== null && $this->license_expiry->isPast();
    }

    public function isLicenseExpiringSoon(int $days = 30): bool
    {
        if (! $this->license_expiry || $this->isLicenseExpired()) {
            return false;
        }

        return $this->license_expiry->between(now(), now()->addDays($days));
    }

    public function isMedicalClearanceExpired(): bool
    {
        return $this->medical_clearance_expiry !== null && $this->medical_clearance_expiry->isPast();
    }

    public function isMedicalClearanceExpiringSoon(int $days = 30): bool
    {
        if (! $this->medical_clearance_expiry || $this->isMedicalClearanceExpired()) {
            return false;
        }

        return $this->medical_clearance_expiry->between(now(), now()->addDays($days));
    }

    /**
     * Determine eligibility to receive a trip dispatch:
     * AC2: Dispatch blocked if driver license has expired.
     * Acceptance Criteria: A driver with an expired license or medical clearance cannot receive a trip dispatch.
     */
    public function isEligibleForDispatch(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && ! $this->isLicenseExpired()
            && ! $this->isMedicalClearanceExpired();
    }

    /**
     * Backward-compatible alias used by older staging code.
     */
    public function isEligible(): bool
    {
        return $this->isEligibleForDispatch();
    }

    /**
     * List all reasons blocking this driver from dispatch.
     */
    public function getComplianceIssues(): array
    {
        $issues = [];

        if ($this->status !== self::STATUS_ACTIVE) {
            $issues[] = "Driver status is currently [{$this->status}] (must be Active).";
        }

        if (! $this->license_expiry) {
            $issues[] = "No commercial driving license expiry date recorded in system.";
        } elseif ($this->isLicenseExpired()) {
            $issues[] = "Commercial driving license [{$this->license_number}] expired on " . $this->license_expiry->format('d M Y') . ".";
        }

        if (! $this->medical_clearance_expiry) {
            $issues[] = "No mandatory medical clearance expiry date recorded in vault.";
        } elseif ($this->isMedicalClearanceExpired()) {
            $issues[] = "Mandatory medical clearance expired on " . $this->medical_clearance_expiry->format('d M Y') . ".";
        }

        return $issues;
    }

    /**
     * Returns overall compliance badge status: 'Compliant' | 'Expiring Soon' | 'Non-Compliant'
     */
    public function getComplianceStatusAttribute(): string
    {
        if ($this->status !== self::STATUS_ACTIVE || $this->isLicenseExpired() || $this->isMedicalClearanceExpired()) {
            return 'Non-Compliant';
        }

        if ($this->isLicenseExpiringSoon(30) || $this->isMedicalClearanceExpiringSoon(30)) {
            return 'Expiring Soon';
        }

        return 'Compliant';
    }

    public function getComplianceBadgeClassAttribute(): string
    {
        return match ($this->compliance_status) {
            'Compliant'     => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            'Expiring Soon' => 'bg-amber-100 text-amber-800 border-amber-300',
            default         => 'bg-red-100 text-red-800 border-red-300',
        };
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    /** Drivers the roster lists: current drivers plus retired ones, which are soft-deleted. */
    public function scopeInRegistry($query)
    {
        return $query->withTrashed()->where(function ($q) {
            $q->whereNull('deleted_at')->orWhere('status', self::STATUS_RETIRED);
        });
    }

    /** Every word must match some field, so a full name such as "Rahim Sheikh" is found. */
    public function scopeMatching($query, string $search)
    {
        foreach (preg_split('/\s+/', trim($search)) as $word) {
            $query->where(function ($q) use ($word) {
                foreach (['first_name', 'last_name', 'license_number', 'NID', 'employee_id', 'contact_phone'] as $field) {
                    $q->orWhere($field, 'like', "%{$word}%");
                }
            });
        }

        return $query;
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeCompliant($query)
    {
        return $query->where('status', self::STATUS_ACTIVE)
            ->where('license_expiry', '>', now())
            ->where('medical_clearance_expiry', '>', now());
    }

    public function scopeNonCompliant($query)
    {
        return $query->where(function ($q) {
            $q->where('status', '!=', self::STATUS_ACTIVE)
              ->orWhere('license_expiry', '<=', now())
              ->orWhere('medical_clearance_expiry', '<=', now());
        });
    }
}
