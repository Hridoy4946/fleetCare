<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class Vendor extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'vendors';

    public const CATEGORIES = ['Repair Workshop', 'Spare Parts Supplier', 'Body Shop', 'Tire Supplier'];

    protected $fillable = ['name', 'category', 'contact_person', 'phone', 'email', 'address', 'active', 'notes', 'score', 'jobs_completed', 'avg_turnaround_days', 'on_time_percent', 'invoice_accuracy_percent'];
    protected $casts = ['active' => 'boolean', 'score' => 'float', 'jobs_completed' => 'integer', 'avg_turnaround_days' => 'float', 'on_time_percent' => 'float', 'invoice_accuracy_percent' => 'float'];

    public function workOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkOrder::class, 'vendor_id');
    }
}
