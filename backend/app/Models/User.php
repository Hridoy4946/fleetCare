<?php

namespace App\Models;

use MongoDB\Laravel\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — User Model
 *
 * System user (all roles share this model).
 * Role authorization is enforced through Gates and Policies.
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $connection = 'mongodb';

    protected $table = 'users';

    // User roles
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_FLEET_MANAGER = 'fleet_manager';
    public const ROLE_DRIVER = 'driver';
    public const ROLE_MAINTENANCE_STAFF = 'maintenance_staff';
    public const ROLE_FINANCE = 'finance';
    public const ROLE_INTERNAL_CLIENT = 'internal_client';
    public const ROLE_CLIENT = 'client';

    // Legacy aliases kept from the main branch User model
    public const ROLE_ADMIN = 'admin';
    public const ROLE_MANAGER = 'manager';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_FLEET_MANAGER,
        self::ROLE_DRIVER,
        self::ROLE_MAINTENANCE_STAFF,
        self::ROLE_FINANCE,
        self::ROLE_INTERNAL_CLIENT,
        self::ROLE_CLIENT,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'department',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    /** Fleet Manager powers; the Super Admin holds them too. */
    public function managesFleet(): bool
    {
        return in_array($this->role, [self::ROLE_SUPER_ADMIN, self::ROLE_FLEET_MANAGER], true);
    }

    /**
     * Driver profile linked to this user.
     */
    public function driverProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Driver::class, 'user_id');
    }
}
