<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AuditLog extends Model
{
    use HasFactory;

    protected $collection = 'audit_logs';
    protected $connection = 'mongodb';

    public $timestamps = true;

    protected $fillable = [
        'actor_id',
        'actor_name',
        'actor_role',
        'action',
        'entity',
        'entity_id',
        'before_after_payload',
        'ip_address',
        'user_agent',
        'timestamp',
    ];

    protected $casts = [
        'before_after_payload' => 'array',
        'timestamp'            => 'datetime',
    ];

    public static function record(
        string $action,
        string $entity,
        string $entityId,
        ?array $before = null,
        ?array $after  = null,
        ?\App\Models\User $actor = null
    ): self {
        $actor = $actor ?? auth()->user();

        return static::create([
            'actor_id'            => optional($actor)->getKey(),
            'actor_name'          => optional($actor)->name,
            'actor_role'          => optional($actor)->role,
            'action'              => $action,
            'entity'              => $entity,
            'entity_id'           => $entityId,
            'before_after_payload'=> ['before' => $before, 'after' => $after],
            'ip_address'          => request()->ip(),
            'user_agent'          => request()->userAgent(),
            'timestamp'           => now(),
        ]);
    }
}

