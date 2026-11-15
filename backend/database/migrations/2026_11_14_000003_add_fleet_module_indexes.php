<?php
use Illuminate\Database\Migrations\Migration;
use MongoDB\Client;
return new class extends Migration {
    public function up(): void {
        $db=(new Client(config('database.connections.mongodb.dsn')))->selectDatabase(config('database.connections.mongodb.database'));
        $db->selectCollection('tires')->createIndex(['serial'=>1],['unique'=>true,'name'=>'tire_serial_unique']);
        $db->selectCollection('tires')->createIndex(['vehicle_id'=>1,'status'=>1,'position'=>1]);
        $db->selectCollection('tire_events')->createIndex(['request_id'=>1],['unique'=>true,'name'=>'tire_request_unique']);
        $db->selectCollection('tire_events')->createIndex(['vehicle_id'=>1,'created_at'=>-1]);
        $db->selectCollection('maintenance_alerts')->createIndex(['vehicle_id'=>1],['unique'=>true,'name'=>'maintenance_vehicle_unique']);
        $db->selectCollection('reorder_alerts')->createIndex(['spare_part_id'=>1],['unique'=>true,'name'=>'reorder_part_unique']);
        $db->selectCollection('work_orders')->createIndex(['vehicle_id'=>1,'status'=>1]);
    }
    public function down(): void {
        // Keep operational records. These indexes can safely remain after rollback.
    }
};
