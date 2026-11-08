<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class StockMovement extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'stock_movements';

    protected $fillable = ['spare_part_id', 'movement_type', 'quantity_delta', 'quantity_before', 'quantity_after', 'unit_cost', 'reference_type', 'reference_id', 'actor_id', 'notes'];
    protected $casts = ['quantity_delta' => 'integer', 'quantity_before' => 'integer', 'quantity_after' => 'integer', 'unit_cost' => 'float'];

    public function part(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SparePart::class, 'spare_part_id');
    }
}
