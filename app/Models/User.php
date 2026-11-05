<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — User Model
 *
 * System user (all roles share this model; role gates are enforced via Gates/Policies).
 *
 * @property string        $_id
 * @property string        $name
 * @property string        $email
 * @property string        $password          bcrypt hashed
 * @property string        $role              super_admin | fleet_manager | driver | maintenance_staff | finance
 * @property string        $department
 * @property bool          $is_active
 * @property \Carbon\Carbon $email_verified_at
 * @property string        $remember_token
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class User extends Model implements \Illuminate\Contracts\Auth\Authenticatable,
                                     \Illuminate\Contracts\Auth\Access\Authorizable,
                                     \Illuminate\Contracts\Auth\CanResetPassword
{
    use HasFactory, Notifiable;
    use \Illuminate\Auth\Authenticatable;
    use \Illuminate\Auth\Access\Authorizable;
    use \Illuminate\Auth\Passwords\CanResetPassword;

    protected $collection = 'users';
    protected $connection = 'mongodb';

    public const ROLE_SUPER_ADMIN        = 'super_admin';
    public const ROLE_FLEET_MANAGER      = 'fleet_manager';
    public const ROLE_DRIVER             = 'driver';
    public const ROLE_MAINTENANCE_STAFF  = 'maintenance_staff';
    public const ROLE_FINANCE            = 'finance';

    public const ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_FLEET_MANAGER,
        self::ROLE_DRIVER,
        self::ROLE_MAINTENANCE_STAFF,
        self::ROLE_FINANCE,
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
        'is_active'         => 'boolean',
        'password'          => 'hashed',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    /**
     * Driver profile linked to this user (if the user has the driver role).
     */
    public function driverProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Driver::class, 'user_id');
    }
}

