<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class StockMovement extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'stock_movements';

    public const TYPE_RECEIPT = 'receipt';
    public const TYPE_ISSUE = 'issue';
    public const TYPE_RETURN = 'return';

    protected $fillable = [
        'movement_ref',
        'spare_part_id',
        'type',
        'quantity',
        'balance_before',
        'balance_after',
        'unit_cost',
        'work_order_id',
        'reference',
        'notes',
        'actor_id',
        'occurred_at',
    ];

    protected $casts = [
        'quantity' => 'float',
        'balance_before' => 'float',
        'balance_after' => 'float',
        'unit_cost' => 'decimal:2',
        'occurred_at' => 'datetime',
    ];
}
