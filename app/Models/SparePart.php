<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class SparePart extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'spare_parts';
    public const CATEGORIES = ['Tire', 'Battery', 'Lubricant', 'Filter', 'Engine', 'Electrical', 'Other'];

    protected $fillable = ['sku', 'name', 'category', 'unit', 'unit_cost', 'stock_quantity', 'reorder_level', 'active', 'notes'];
    protected $casts = ['unit_cost' => 'float', 'stock_quantity' => 'integer', 'reorder_level' => 'integer', 'active' => 'boolean'];

    public function movements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StockMovement::class, 'spare_part_id');
    }

    public function isLowStock(): bool
    {
        return (int) $this->stock_quantity <= (int) $this->reorder_level;
    }
}
