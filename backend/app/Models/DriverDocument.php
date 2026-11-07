<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Laravel\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;

/**
 * FleetCare — DriverDocument Model (MongoDB Eloquent)
 *
 * Feature 2: Driver License & Compliance Document Vault
 *
 * @property string        $_id
 * @property string        $driver_id
 * @property string        $document_type     Driving License | National ID (NID) | Medical Clearance | Training Certificate | Police Clearance | Drug Test Report | Other
 * @property string        $document_number
 * @property \Carbon\Carbon $issue_date
 * @property \Carbon\Carbon $expiry_date
 * @property string        $file_path
 * @property string        $file_name
 * @property int           $file_size
 * @property string        $mime_type
 * @property string        $status            Valid | Expiring Soon | Expired | Under Review
 * @property string        $verified_by
 * @property \Carbon\Carbon $verified_at
 * @property string        $notes
 */
class DriverDocument extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'driver_documents';
    protected $connection = 'mongodb';

    public const TYPE_DRIVING_LICENSE      = 'Driving License';
    public const TYPE_NID                  = 'National ID (NID)';
    public const TYPE_MEDICAL_CLEARANCE    = 'Medical Clearance';
    public const TYPE_TRAINING_CERTIFICATE = 'Training Certificate';
    public const TYPE_POLICE_CLEARANCE     = 'Police Clearance';
    public const TYPE_DRUG_TEST            = 'Drug Test Report';
    public const TYPE_OTHER                = 'Other Document';

    public const DOCUMENT_TYPES = [
        self::TYPE_DRIVING_LICENSE,
        self::TYPE_NID,
        self::TYPE_MEDICAL_CLEARANCE,
        self::TYPE_TRAINING_CERTIFICATE,
        self::TYPE_POLICE_CLEARANCE,
        self::TYPE_DRUG_TEST,
        self::TYPE_OTHER,
    ];

    public const STATUS_VALID         = 'Valid';
    public const STATUS_EXPIRING_SOON = 'Expiring Soon';
    public const STATUS_EXPIRED       = 'Expired';
    public const STATUS_UNDER_REVIEW  = 'Under Review';

    protected $fillable = [
        'driver_id',
        'document_type',
        'document_number',
        'issue_date',
        'expiry_date',
        'file_path',
        'file_name',
        'file_size',
        'mime_type',
        'status',
        'verified_by',
        'verified_at',
        'notes',
    ];

    protected $casts = [
        'issue_date'  => 'datetime',
        'expiry_date' => 'datetime',
        'verified_at' => 'datetime',
        'file_size'   => 'integer',
        'deleted_at'  => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    public function driver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    // -----------------------------------------------------------------------
    // Status & Compliance Helpers
    // -----------------------------------------------------------------------

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isPast();
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        if (! $this->expiry_date || $this->isExpired()) {
            return false;
        }

        return $this->expiry_date->between(now(), now()->addDays($days));
    }

    public function computeStatus(): string
    {
        return $this->computed_status;
    }

    /**
     * Compute current dynamic status of this compliance document.
     */
    public function getComputedStatusAttribute(): string
    {
        if (! $this->expiry_date) {
            return self::STATUS_VALID;
        }

        if ($this->isExpired()) {
            return self::STATUS_EXPIRED;
        }

        if ($this->isExpiringSoon(30)) {
            return self::STATUS_EXPIRING_SOON;
        }

        return self::STATUS_VALID;
    }

    /**
     * Human-readable badge color mapping.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->computed_status) {
            self::STATUS_VALID         => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::STATUS_EXPIRING_SOON => 'bg-amber-100 text-amber-800 border-amber-200',
            self::STATUS_EXPIRED       => 'bg-red-100 text-red-800 border-red-200',
            default                    => 'bg-slate-100 text-slate-800 border-slate-200',
        };
    }
}

