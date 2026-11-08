<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class MaintenanceAlert extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'maintenance_alerts';

    protected $fillable = ['vehicle_id', 'rule_key', 'severity', 'message', 'status', 'threshold_km', 'odometer_km', 'due_date', 'triggered_at', 'resolved_at'];
    protected $casts = ['threshold_km' => 'float', 'odometer_km' => 'float', 'due_date' => 'datetime', 'triggered_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }
}
