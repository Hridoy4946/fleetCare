<?php
use Illuminate\Database\Migrations\Migration;
use App\Support\{MongoConnection,MongoIndexes};
return new class extends Migration {
    public function up(): void {
        $db=MongoConnection::client()->selectDatabase(config('database.connections.mongodb.database'));
        MongoIndexes::ensure($db->selectCollection('tires'),['serial'=>1],['unique'=>true, 'name'=>'tire_serial_unique']);
        MongoIndexes::ensure($db->selectCollection('tires'),['vehicle_id'=>1, 'status'=>1, 'position'=>1],[]);
        MongoIndexes::ensure($db->selectCollection('tire_events'),['request_id'=>1],['unique'=>true, 'name'=>'tire_request_unique']);
        MongoIndexes::ensure($db->selectCollection('tire_events'),['vehicle_id'=>1, 'created_at'=>-1],[]);
        MongoIndexes::ensure($db->selectCollection('maintenance_alerts'),['vehicle_id'=>1, 'rule_key'=>1],['unique'=>true]);
        MongoIndexes::ensure($db->selectCollection('reorder_alerts'),['spare_part_id'=>1],['unique'=>true]);
        MongoIndexes::ensure($db->selectCollection('work_orders'),['vehicle_id'=>1, 'status'=>1],[]);
    }
    public function down(): void { /* Retain operational records and indexes. */ }
};
