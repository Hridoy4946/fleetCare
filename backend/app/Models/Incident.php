<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use MongoDB\Laravel\Eloquent\Model;
use MongoDB\Operation\FindOneAndUpdate;

/**
 * FleetCare — Incident Model (Feature 13: incident and accident log)
 *
 * Drivers report incidents with 1–5 photos; fleet managers move them through
 * open → under_investigation → closed. Photos, the investigation record and
 * the status timeline are embedded in the incident document.
 *
 * Embedded arrays are stored as native BSON (no Eloquent array casts), so
 * they stay queryable in MongoDB rather than becoming JSON strings.
 *
 * @property string              $_id
 * @property string              $reference_code   INC-YYYYMM-NNNN, unique
 * @property string|null         $trip_id
 * @property string              $vehicle_id
 * @property string              $driver_id
 * @property string              $category         collision | breakdown | near_miss
 * @property string              $severity         minor | moderate | severe | critical
 * @property string              $location         Address or "lat, lng"
 * @property \Carbon\Carbon      $occurred_at
 * @property string              $description
 * @property array               $photos           [{path, original_name, uploaded_at}]
 * @property string              $status           open | under_investigation | closed
 * @property array|null          $investigation    {investigated_by, investigator_name, closure_note, driver_at_fault, updated_at}
 * @property array               $status_history   [{from, to, by, by_name, note, at}]
 * @property string              $reported_by      users._id of whoever filed it
 */
class Incident extends Model
{
    use HasFactory;

    protected $connection = 'mongodb';

    protected $collection = 'incidents';

    public const CATEGORIES = [
        'collision' => 'Collision',
        'breakdown' => 'Breakdown',
        'near_miss' => 'Near miss',
    ];

    public const SEVERITIES = [
        'minor'    => 'Minor',
        'moderate' => 'Moderate',
        'severe'   => 'Severe',
        'critical' => 'Critical',
    ];

    public const STATUS_OPEN                = 'open';
    public const STATUS_UNDER_INVESTIGATION = 'under_investigation';
    public const STATUS_CLOSED              = 'closed';

    public const STATUSES = [
        self::STATUS_OPEN                => 'Open',
        self::STATUS_UNDER_INVESTIGATION => 'Under investigation',
        self::STATUS_CLOSED              => 'Closed',
    ];

    /** Allowed next statuses. Closed is final. */
    public const TRANSITIONS = [
        self::STATUS_OPEN                => [self::STATUS_UNDER_INVESTIGATION],
        self::STATUS_UNDER_INVESTIGATION => [self::STATUS_CLOSED],
        self::STATUS_CLOSED              => [],
    ];

    public const MIN_PHOTOS = 1;
    public const MAX_PHOTOS = 5;
    public const MIN_CLOSURE_NOTE = 15;

    /** Photos live in storage/app/public/incidents/{reference_code}/. */
    public const PHOTO_DISK = 'public';
    public const PHOTO_DIR  = 'incidents';

    protected $fillable = [
        'reference_code',
        'trip_id',
        'vehicle_id',
        'driver_id',
        'category',
        'severity',
        'location',
        'occurred_at',
        'description',
        'photos',
        'status',
        'investigation',
        'status_history',
        'reported_by',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => self::STATUS_OPEN,
    ];

    // -----------------------------------------------------------------------
    // Reference codes
    // -----------------------------------------------------------------------

    /**
     * Next reference code for the current month, e.g. INC-202611-0042.
     *
     * Uses an atomic $inc on a per-month counter document, so two reports
     * filed at the same moment can never receive the same code.
     */
    public static function nextReferenceCode(?Carbon $at = null): string
    {
        $period = ($at ?? now())->format('Ym');

        $counter = DB::connection('mongodb')->getCollection('incident_counters')->findOneAndUpdate(
            ['_id' => 'INC-'.$period],
            ['$inc' => ['seq' => 1]],
            [
                'upsert'         => true,
                'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER,
                'typeMap'        => ['root' => 'array'],
            ],
        );

        return sprintf('INC-%s-%04d', $period, (int) $counter['seq']);
    }

    public static function photoDirectory(string $referenceCode): string
    {
        return self::PHOTO_DIR.'/'.$referenceCode;
    }

    // -----------------------------------------------------------------------
    // Workflow
    // -----------------------------------------------------------------------

    /** @return list<string> */
    public function nextStatuses(): array
    {
        return self::TRANSITIONS[$this->status] ?? [];
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }

    /**
     * Move the incident to $status, record who did it and append to the timeline.
     *
     * @throws LogicException when the transition is not allowed or a closure note is missing
     */
    public function transitionTo(string $status, User $actor, ?string $note = null, ?bool $driverAtFault = null): void
    {
        if (! $this->canTransitionTo($status)) {
            throw new LogicException("Incident {$this->reference_code} cannot move from {$this->status} to {$status}.");
        }

        $note = $note === null ? null : trim($note);

        if ($status === self::STATUS_CLOSED && mb_strlen((string) $note) < self::MIN_CLOSURE_NOTE) {
            throw new LogicException('A closure note of at least '.self::MIN_CLOSURE_NOTE.' characters is required to close an incident.');
        }

        $timestamp = now()->toIso8601String();
        $actorId   = (string) $actor->getKey();

        $investigation = array_merge($this->investigation ?? [], [
            'investigated_by'   => $actorId,
            'investigator_name' => $actor->name,
            'updated_at'        => $timestamp,
        ]);

        if ($status === self::STATUS_CLOSED) {
            $investigation['closure_note']    = $note;
            $investigation['driver_at_fault'] = $driverAtFault;
        }

        $history   = $this->status_history ?? [];
        $history[] = [
            'from'    => $this->status,
            'to'      => $status,
            'by'      => $actorId,
            'by_name' => $actor->name,
            'note'    => $note ?: null,
            'at'      => $timestamp,
        ];

        $this->status         = $status;
        $this->investigation  = $investigation;
        $this->status_history = $history;
        $this->save();
    }

    // -----------------------------------------------------------------------
    // Relationships (read-only lookups into teammate collections)
    // -----------------------------------------------------------------------

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }

    // -----------------------------------------------------------------------
    // Scopes and access (role helpers shared with Features 7 and 8, see FuelLog)
    // -----------------------------------------------------------------------

    public function scopeOfStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /** Not yet closed. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_CLOSED);
    }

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
    // Display helpers
    // -----------------------------------------------------------------------

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function getSeverityLabelAttribute(): string
    {
        return self::SEVERITIES[$this->severity] ?? ucfirst((string) $this->severity);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function getSeverityBadgeAttribute(): string
    {
        return match ($this->severity) {
            'critical' => 'bg-red-600 text-white',
            'severe'   => 'bg-orange-100 text-orange-800 ring-1 ring-orange-300',
            'moderate' => 'bg-amber-100 text-amber-800',
            default    => 'bg-slate-100 text-slate-700',
        };
    }

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN                => 'bg-blue-100 text-blue-800',
            self::STATUS_UNDER_INVESTIGATION => 'bg-purple-100 text-purple-800',
            default                          => 'bg-emerald-100 text-emerald-800',
        };
    }

    public function getPhotoCountAttribute(): int
    {
        return count($this->photos ?? []);
    }
}
