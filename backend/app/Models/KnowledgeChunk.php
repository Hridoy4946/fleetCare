<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * FleetCare — KnowledgeChunk Model (MongoDB Eloquent)
 *
 * Stores RBAC-tagged documentation chunks for the read-only Sprint 4 RAG Assistant.
 *
 * @property string      $_id
 * @property string      $chunk_id
 * @property string      $source
 * @property string      $section
 * @property string      $content
 * @property array       $allowed_roles
 * @property array|null  $embedding
 * @property array       $keywords
 * @property \Carbon\Carbon|null $updated_at
 */
class KnowledgeChunk extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'knowledge_chunks';

    protected $fillable = [
        'chunk_id',
        'source',
        'section',
        'content',
        'allowed_roles',
        'embedding',
        'keywords',
    ];

    protected $casts = [
        'updated_at'    => 'datetime',
        'created_at'    => 'datetime',
    ];
}
