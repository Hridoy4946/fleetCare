<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — Vendor Model (MongoDB Eloquent)
 *
 * Feature 3: Third-Party Vendor & Repair Shop Directory with Performance Scoring
 *
 * Student: Projukti Sinha (23301518)
 *
 * @property string        $_id
 * @property string        $vendor_ref           Unique vendor reference (e.g. VND-0001)
 * @property string        $business_name
 * @property string        $vendor_type          repair_workshop | spare_parts_supplier | body_shop
 * @property string        $contact_person
 * @property string        $phone
 * @property string        $email
 * @property string        $address
 * @property array         $service_specialties  e.g. ['Engine Repair', 'Brakes']
 * @property bool          $is_active
 * @property string        $notes
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class Vendor extends Model
{
    use HasFactory;

    protected $connection = 'mongodb';
    protected $table = 'vendors';

    // Vendor types
    public const TYPE_REPAIR_WORKSHOP     = 'repair_workshop';
    public const TYPE_SPARE_PARTS_SUPPLIER = 'spare_parts_supplier';
    public const TYPE_BODY_SHOP           = 'body_shop';

    public const TYPES = [
        self::TYPE_REPAIR_WORKSHOP     => 'Repair Workshop',
        self::TYPE_SPARE_PARTS_SUPPLIER => 'Spare Parts Supplier',
        self::TYPE_BODY_SHOP           => 'Body Shop',
    ];

    // Common service specialties for reference
    public const SPECIALTIES = [
        'Engine Repair',
        'Transmission',
        'Brakes & Suspension',
        'Electrical Systems',
        'Body & Paint',
        'Tyre & Wheel',
        'AC & Cooling',
        'Oil & Lubrication',
        'General Service',
        'Spare Parts Supply',
        'Windshield & Glass',
        'Exhaust Systems',
    ];

    protected $fillable = [
        'vendor_ref',
        'business_name',
        'vendor_type',
        'contact_person',
        'phone',
        'email',
        'address',
        'service_specialties',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'service_specialties' => 'array',
        'is_active'           => 'boolean',
    ];

    // -----------------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------------

    /**
     * Work orders assigned to this vendor.
     */
    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class, 'vendor_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('vendor_type', $type);
    }

    /**
     * Search vendors by business name, contact person, email, phone, or vendor ref.
     */
    public function scopeFilterSearch($query, ?string $term)
    {
        if (empty($term)) {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('business_name', 'like', "%{$term}%")
              ->orWhere('contact_person', 'like', "%{$term}%")
              ->orWhere('email', 'like', "%{$term}%")
              ->orWhere('phone', 'like', "%{$term}%")
              ->orWhere('vendor_ref', 'like', "%{$term}%");
        });
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Get the human-readable vendor type label.
     */
    public function getTypeLabel(): string
    {
        return self::TYPES[$this->vendor_type] ?? $this->vendor_type;
    }

    /**
     * Generate the next vendor reference.
     */
    public static function generateNextRef(): string
    {
        $last = static::orderByDesc('vendor_ref')->first();

        if ($last && preg_match('/VND-(\d+)/', $last->vendor_ref, $m)) {
            $next = (int) $m[1] + 1;
        } else {
            $next = 1;
        }

        return 'VND-' . str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Completed work orders for performance scoring.
     */
    public function completedWorkOrders()
    {
        return $this->workOrders()->whereIn('status', [
            WorkOrder::STATUS_COMPLETED,
            WorkOrder::STATUS_CLOSED,
        ]);
    }
}
