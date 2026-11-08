<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class ReorderAlert extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'reorder_alerts';

    protected $fillable = ['spare_part_id', 'sku', 'name', 'status', 'current_stock', 'reorder_level', 'raised_at', 'resolved_at'];
    protected $casts = ['current_stock' => 'integer', 'reorder_level' => 'integer', 'raised_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function part(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SparePart::class, 'spare_part_id');
    }
}
