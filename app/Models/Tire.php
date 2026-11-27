<?php
namespace App\Models;
use MongoDB\Laravel\Eloquent\Model;
class Tire extends Model
{
    public const STATUS_IN_STOCK='Stored';
    public const STATUS_INSTALLED='Installed';
    public const STATUS_RETIRED='Retired';
    public const POSITIONS=\App\Services\TireService::POSITIONS;
    public function vehicle(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Vehicle::class,'vehicle_id'); }
    public function needsReplacement(): bool { return $this->tread_mm !== null && $this->tread_mm <= $this->minimum_tread_mm; }
    protected static function booted(): void {
        static::saving(function (Tire $tire) {
            if ($tire->serial) $tire->serial_number=$tire->serial;
        });
    }
    protected $connection = 'mongodb';
    protected $table = 'tires';
    protected $guarded = [];
    protected $casts = ['rotation_history'=>'array','tread_history'=>'array','tread_mm'=>'float','minimum_tread_mm'=>'float','purchase_cost'=>'float','replacement_required'=>'boolean'];
}
