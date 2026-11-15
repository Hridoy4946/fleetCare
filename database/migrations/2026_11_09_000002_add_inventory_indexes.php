<?php
use Illuminate\Database\Migrations\Migration;
use App\Support\{MongoConnection,MongoIndexes};
return new class extends Migration {
    public function up(): void {
        $db=MongoConnection::client()->selectDatabase(config('database.connections.mongodb.database'));
        MongoIndexes::ensure($db->selectCollection('spare_parts'),['sku'=>1],['unique'=>true, 'name'=>'inventory_sku_unique']);
        MongoIndexes::ensure($db->selectCollection('spare_parts'),['name'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('spare_parts'),['is_active'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['movement_ref'=>1],['unique'=>true, 'name'=>'stock_movement_ref_unique']);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['spare_part_id'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['work_order_id'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['occurred_at'=>1],[]);
    }
    public function down(): void { /* Retain operational records and indexes. */ }
};
