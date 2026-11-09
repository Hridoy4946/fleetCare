<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    protected $connection = 'mongodb';

    public function up(): void
    {
        Schema::connection('mongodb')->table(
            'spare_parts',
            function (Blueprint $collection) {
                $collection->unique('sku', 'inventory_sku_unique');
                $collection->index('name', 'inventory_name_index');
                $collection->index(
                    'is_active',
                    'inventory_active_index'
                );
            }
        );

        Schema::connection('mongodb')->table(
            'stock_movements',
            function (Blueprint $collection) {
                $collection->unique(
                    'movement_ref',
                    'stock_movement_ref_unique'
                );
                $collection->index(
                    'spare_part_id',
                    'stock_movement_part_index'
                );
                $collection->index(
                    'work_order_id',
                    'stock_movement_order_index'
                );
                $collection->index(
                    'occurred_at',
                    'stock_movement_date_index'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::connection('mongodb')->table(
            'stock_movements',
            function (Blueprint $collection) {
                $collection->dropIndex('stock_movement_ref_unique');
                $collection->dropIndex('stock_movement_part_index');
                $collection->dropIndex('stock_movement_order_index');
                $collection->dropIndex('stock_movement_date_index');
            }
        );

        Schema::connection('mongodb')->table(
            'spare_parts',
            function (Blueprint $collection) {
                $collection->dropIndex('inventory_sku_unique');
                $collection->dropIndex('inventory_name_index');
                $collection->dropIndex('inventory_active_index');
            }
        );
    }
};