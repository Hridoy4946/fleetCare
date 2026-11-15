<?php
namespace App\Models;
use MongoDB\Laravel\Eloquent\Model;
class Tire extends Model
{
    protected $connection = 'mongodb';
    protected $table = 'tires';
    protected $guarded = [];
    protected $casts = ['tread_mm'=>'float','minimum_tread_mm'=>'float','purchase_cost'=>'float','replacement_required'=>'boolean'];
}
