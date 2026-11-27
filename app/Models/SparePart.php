<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class SparePart extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'spare_parts';

    public const CATEGORIES = [
        'tire' => 'Tire',
        'battery' => 'Battery',
        'lubricant' => 'Lubricant',
        'filter' => 'Filter',
        'brake' => 'Brake Component',
        'electrical' => 'Electrical Component',
        'other' => 'Other',
    ];

    public const UNITS = [
        'piece' => 'Piece',
        'litre' => 'Litre',
        'set' => 'Set',
        'bottle' => 'Bottle',
    ];

    protected $fillable = [
        'sku',
        'name',
        'category',
        'unit',
        'reorder_level',
        'unit_cost',
        'location',
        'notes',
        'is_active',
    ];

    protected $attributes = [
        'quantity_in_stock' => 0,
        'reorder_level' => 5,
        'unit_cost' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'quantity_in_stock' => 'float',
        'reorder_level' => 'float',
        'unit_cost' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function isLowStock(): bool
    {
        return $this->is_active
            && $this->quantity_in_stock <= $this->reorder_level;
    }

    public function scopeFilterSearch($query, ?string $term)
    {
        $term = trim($term ?? '');

        if ($term === '') {
            return $query;
        }

        return $query->where(function ($query) use ($term) {
            $query->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%");
        });
    }
}
