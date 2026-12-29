<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * FleetCare — AuditLog Model
 *
 * Immutable record of every significant user action performed in the system.
 * AuditLogs are NEVER soft-deleted; records must be preserved for compliance.
 *
 * @property string        $_id
 * @property string        $actor_id          _id of the user who performed the action
 * @property string        $actor_name        Snapshot of user's name at time of action
 * @property string        $actor_role        Snapshot of user's role at time of action
 * @property string        $action            e.g. vehicle.created, trip.dispatched
 * @property string        $entity            Model class name  e.g. Vehicle, Trip
 * @property string        $entity_id         _id of the affected document
 * @property array         $before_after_payload  { before: {...}, after: {...} }
 * @property string        $ip_address
 * @property string        $user_agent
 * @property \Carbon\Carbon $timestamp
 */
class AuditLog extends Model
{
    use HasFactory;

    protected $table = 'audit_logs';
    protected $connection = 'mongodb';

    /**
     * AuditLogs must never be mass-deletable via Eloquent.
     * No SoftDeletes trait applied by design.
     */

    /**
     * Timestamps: Laravel sets `created_at` / `updated_at` automatically.
     * We alias `created_at` as `timestamp` via accessor for domain readability.
     */
    public $timestamps = true;

    protected $fillable = [
        'actor_id',
        'actor_name',
        'actor_role',
        'action',
        'entity',
        'entity_id',
        'summary',
        'before_after_payload',
        'metadata',
        'ip_address',
        'user_agent',
        'timestamp',
    ];

    protected $casts = [
        'before_after_payload' => 'array',
        'metadata'             => 'array',
        'timestamp'            => 'datetime',
    ];

    // -----------------------------------------------------------------------
    // Accessors
    // -----------------------------------------------------------------------

    public function getEntityTypeAttribute(): ?string
    {
        return $this->entity;
    }

    public function getBeforeAttribute(): ?array
    {
        return $this->before_after_payload['before'] ?? null;
    }

    public function getAfterAttribute(): ?array
    {
        return $this->before_after_payload['after'] ?? null;
    }

    // -----------------------------------------------------------------------
    // Factory helper — called by AuditLogger and controllers/services
    // -----------------------------------------------------------------------

    /**
     * Persist a new audit event (convenience static factory).
     *
     * @param string      $action   e.g. 'vehicle.lifecycle_changed'
     * @param string      $entity   Model class short name
     * @param string      $entityId MongoDB _id of affected document
     * @param array|null  $before   State snapshot before the action
     * @param array|null  $after    State snapshot after the action
     * @param \App\Models\User|null $actor Defaults to authenticated user
     * @param string|null $summary  Optional human-readable summary
     * @param array       $metadata Optional extra metadata
     */
    public static function record(
        string $action,
        string $entity,
        string $entityId,
        ?array $before = null,
        ?array $after  = null,
        ?\App\Models\User $actor = null,
        ?string $summary = null,
        array $metadata = []
    ): self {
        $actor = $actor ?? auth()->user();
        $actorName = optional($actor)->name ?? 'System';

        $resolvedSummary = $summary ?? sprintf(
            '%s performed %s on %s%s',
            $actorName,
            $action,
            $entity,
            $entityId !== '' ? " #{$entityId}" : ''
        );

        return static::create([
            'actor_id'             => optional($actor)->getKey() ? (string) optional($actor)->getKey() : null,
            'actor_name'           => optional($actor)->name,
            'actor_role'           => optional($actor)->role,
            'action'               => $action,
            'entity'               => $entity,
            'entity_id'            => $entityId,
            'summary'              => $resolvedSummary,
            'before_after_payload' => ['before' => $before, 'after' => $after],
            'metadata'             => ! empty($metadata) ? $metadata : null,
            'ip_address'           => app()->runningInConsole() ? 'cli' : request()->ip(),
            'user_agent'           => app()->runningInConsole() ? 'console' : request()->userAgent(),
            'timestamp'            => now(),
        ]);
    }

    // -----------------------------------------------------------------------
    // Scopes
    // -----------------------------------------------------------------------

    /**
     * Scope: filter by acting user.
     */
    public function scopeByActor(\Illuminate\Database\Eloquent\Builder $query, string $actorId): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('actor_id', $actorId);
    }

    /**
     * Scope: filter by entity type (e.g. 'Vehicle').
     */
    public function scopeForEntity(\Illuminate\Database\Eloquent\Builder $query, string $entity): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('entity', $entity);
    }

    /**
     * Scope: filter by action prefix (e.g. 'vehicle.').
     */
    public function scopeAction(\Illuminate\Database\Eloquent\Builder $query, string $action): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('action', 'like', $action . '%');
    }
}
