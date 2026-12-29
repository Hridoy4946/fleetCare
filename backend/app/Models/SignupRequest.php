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

    /** Roles a visitor may ask for. Super Admin can never be requested. */
    public const REQUESTABLE_ROLES = [
        User::ROLE_FLEET_MANAGER     => 'Fleet Manager',
        User::ROLE_MAINTENANCE_STAFF => 'Maintenance Staff',
        User::ROLE_FINANCE           => 'Finance',
        User::ROLE_DRIVER            => 'Driver',
        User::ROLE_INTERNAL_CLIENT   => 'Client',
    ];

    protected $fillable = [
        'name', 'email', 'password', 'role', 'department',
        'status', 'reviewed_by', 'reviewed_at', 'rejection_reason',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'password'    => 'hashed',
        'reviewed_at' => 'datetime',
    ];

    public function roleLabel(): string
    {
        return self::REQUESTABLE_ROLES[$this->role] ?? $this->role;
    }
}
