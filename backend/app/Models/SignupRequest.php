<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/** A request for an account, waiting for a Super Admin to approve or reject it. */
class SignupRequest extends Model
{
    protected $connection = 'mongodb';

    protected $table = 'signup_requests';

    public const STATUS_PENDING = 'Pending';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_REJECTED = 'Rejected';

    /** Roles a visitor may ask for. Staff accounts are issued by the system, never requested. */
    public const REQUESTABLE_ROLES = [
        User::ROLE_DRIVER          => 'Driver',
        User::ROLE_INTERNAL_CLIENT => 'Client',
    ];

    protected $fillable = [
        'name', 'email', 'password', 'role', 'department',
        // Drivers only: copied into the driver profile on approval.
        'contact_phone', 'NID', 'license_number', 'license_class', 'license_expiry', 'medical_clearance_expiry',
        'status', 'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'password'                 => 'hashed',
        'reviewed_at'              => 'datetime',
        'license_expiry'           => 'datetime',
        'medical_clearance_expiry' => 'datetime',
    ];

    public function roleLabel(): string
    {
        return self::REQUESTABLE_ROLES[$this->role] ?? ucwords(str_replace('_', ' ', $this->role));
    }
}
