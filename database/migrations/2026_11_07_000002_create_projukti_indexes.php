<?php
use Illuminate\Database\Migrations\Migration;
use App\Support\{MongoConnection,MongoIndexes};
return new class extends Migration {
    public function up(): void {
        $db=MongoConnection::client()->selectDatabase(config('database.connections.mongodb.database'));
        MongoIndexes::ensure($db->selectCollection('vendors'),['category'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('vendors'),['active'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('vendors'),['score'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('spare_parts'),['sku'=>1],['unique'=>true]);
        MongoIndexes::ensure($db->selectCollection('spare_parts'),['category'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('spare_parts'),['active'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('reorder_alerts'),['spare_part_id'=>1],['unique'=>true]);
        MongoIndexes::ensure($db->selectCollection('reorder_alerts'),['status'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['spare_part_id'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['reference_id'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('stock_movements'),['created_at'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('work_orders'),['vendor_id'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('work_orders'),['completed_date'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('maintenance_alerts'),['vehicle_id'=>1, 'rule_key'=>1],['unique'=>true]);
        MongoIndexes::ensure($db->selectCollection('maintenance_alerts'),['status'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('maintenance_alerts'),['severity'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('tires'),['serial_number'=>1],['unique'=>true]);
        MongoIndexes::ensure($db->selectCollection('tires'),['vehicle_id'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('tires'),['status'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('tires'),['replacement_required'=>1],[]);
    }
    public function down(): void { /* Retain operational records and indexes. */ }
};
