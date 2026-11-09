<?php

namespace App\Models;

use App\Services\TripCostService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use MongoDB\Laravel\Eloquent\Model;

/**
 * FleetCare — TollExpense Model (Feature 8: toll and parking expenses)
 *
 * Every expense belongs to a trip. Creating, changing or deleting one rolls
 * the trip's operating cost up again (TripCostService), so trips.cost_components
 * always matches the ledgers.
 *
 * @property string              $_id
 * @property string              $trip_id
 * @property string              $vehicle_id     Copied from the trip when logged
 * @property string              $driver_id      Copied from the trip when logged
 * @property string              $type           toll | parking
 * @property string              $location_name
 * @property float               $amount         BDT
 * @property string|null         $receipt_path   Path on the "public" disk, under receipts/tolls/
 * @property string              $logged_by      users._id of whoever submitted it
 * @property \Carbon\Carbon      $logged_at
 */
class TollExpense extends Model
{
    use HasFactory;

    protected $connection = 'mongodb';

    protected $collection = 'toll_expenses';

    public const TYPE_TOLL    = 'toll';
    public const TYPE_PARKING = 'parking';

    public const TYPES = [
        self::TYPE_TOLL    => 'Toll',
        self::TYPE_PARKING => 'Parking',
    ];

    /** Disk and directory for receipt uploads (storage/app/public/receipts/tolls). */
    public const RECEIPT_DISK = 'public';
    public const RECEIPT_DIR  = 'receipts/tolls';

    protected $fillable = [
        'trip_id',
        'vehicle_id',
        'driver_id',
        'type',
        'location_name',
        'amount',
        'receipt_path',
        'logged_by',
        'logged_at',
    ];

    protected $casts = [
        'amount'    => 'float',
        'logged_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Keep trips.cost_components in step with this ledger.
        static::saved(function (TollExpense $expense) {
            if (! $expense->wasRecentlyCreated && ! $expense->wasChanged(['trip_id', 'type', 'amount'])) {
                return;
            }

            $costs = app(TripCostService::class);
            $costs->recalculateTripOperatingCost($expense->trip_id);

            if ($expense->wasChanged('trip_id') && $expense->getOriginal('trip_id')) {
                $costs->recalculateTripOperatingCost($expense->getOriginal('trip_id'));
            }
        });

        static::deleted(function (TollExpense $expense) {
            app(TripCostService::class)->recalculateTripOperatingCost($expense->trip_id);

            if ($expense->receipt_path) {
                Storage::disk(self::RECEIPT_DISK)->delete($expense->receipt_path);
            }
        });
    }

    // -----------------------------------------------------------------------
    // Relationships (read-only lookups into teammate collections)
    // -----------------------------------------------------------------------

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * Managers see every expense; drivers only their own; everyone else none.
     * Role helpers are shared with Feature 7 (see FuelLog).
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (FuelLog::managesFleet($user)) {
            return $query;
        }

        $driver = FuelLog::driverProfileFor($user);

        return $driver
            ? $query->where('driver_id', (string) $driver->getKey())
            : $query->whereNull('_id'); // every document has an _id, so this matches nothing
    }

    public function isVisibleTo(?User $user): bool
    {
        if (FuelLog::managesFleet($user)) {
            return true;
        }

        $driver = FuelLog::driverProfileFor($user);

        return $driver !== null && (string) $driver->getKey() === (string) $this->driver_id;
    }

    // -----------------------------------------------------------------------
    // Derived values
    // -----------------------------------------------------------------------

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getReceiptIsPdfAttribute(): bool
    {
        return $this->receipt_path !== null && str_ends_with(strtolower($this->receipt_path), '.pdf');
    }
}
