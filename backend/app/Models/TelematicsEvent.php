<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class TelematicsEvent extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'telematics_events';

    public const TYPES = [
        'position', 'harsh_braking', 'speeding', 'harsh_acceleration',
        'sharp_cornering', 'idling',
    ];

    protected $casts = [
        'recorded_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'speed_kmh' => 'float',
        'fuel_percentage' => 'float',
    ];

    public function toFeedPayload(): array
    {
        return [
            'trip_id' => $this->trip_id,
            'source' => $this->source ?? 'device',
            'recorded_at' => $this->recorded_at?->toIso8601String(),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'speed_kmh' => $this->speed_kmh,
            'fuel_percentage' => $this->fuel_percentage,
            'event_type' => $this->event_type,
            'severity' => $this->severity,
        ];
    }
}
