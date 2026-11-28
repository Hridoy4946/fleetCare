<?php
namespace App\Models;
use MongoDB\Laravel\Eloquent\Model;
class TireEvent extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'tire_events';
    protected $guarded = [];
}
