<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    protected $connection = 'mongodb';

    public function up(): void
    {
        Schema::connection('mongodb')->table('vendors', function (Blueprint $collection): void {
            $collection->index('category');
            $collection->index('active');
            $collection->index('score');
        });
        Schema::connection('mongodb')->table('spare_parts', function (Blueprint $collection): void {
            $collection->unique('sku');
            $collection->index('category');
            $collection->index('active');
        });
        Schema::connection('mongodb')->table('reorder_alerts', function (Blueprint $collection): void {
            $collection->unique('spare_part_id');
            $collection->index('status');
        });
        Schema::connection('mongodb')->table('stock_movements', function (Blueprint $collection): void {
            $collection->index('spare_part_id');
            $collection->index('reference_id');
            $collection->index('created_at');
        });
        Schema::connection('mongodb')->table('work_orders', function (Blueprint $collection): void {
            $collection->index('vendor_id');
            $collection->index('completed_date');
        });
        Schema::connection('mongodb')->table('maintenance_alerts', function (Blueprint $collection): void {
            $collection->unique(['vehicle_id', 'rule_key']);
            $collection->index('status');
            $collection->index('severity');
        });
        Schema::connection('mongodb')->table('tires', function (Blueprint $collection): void {
            $collection->unique('serial_number');
            $collection->index('vehicle_id');
            $collection->index('status');
            $collection->index('replacement_required');
        });
    }

    public function down(): void
    {
        foreach (['vendors', 'spare_parts', 'stock_movements', 'reorder_alerts', 'maintenance_alerts', 'tires'] as $name) {
            Schema::connection('mongodb')->table($name, fn (Blueprint $collection) => $collection->dropAllIndexes());
        }
        // Preserve other teams' work_orders indexes; no destructive rollback on shared collection.
    }
};
