<?php
namespace App\Services;
use App\Models\Vehicle;
use App\Models\SparePart;
use MongoDB\Client;
use MongoDB\BSON\UTCDateTime;
class FleetAlertService {
    public function refresh(): array {
        $db=(\App\Support\MongoConnection::client(config('database.connections.mongodb.dsn')))->selectDatabase(config('database.connections.mongodb.database'));
        $stamp=new UTCDateTime(); $maintenance=0; $reorder=0;
        $policy=app(MaintenanceThresholdService::class);
        foreach(Vehicle::all() as $vehicle) {
            $state=$policy->evaluate($vehicle);
            $active=$vehicle->lifecycle_state!==Vehicle::LIFECYCLE_RETIRED && $state['warning'];
            $db->selectCollection('maintenance_alerts')->updateOne(['vehicle_id'=>(string)$vehicle->getKey(),'rule_key'=>'fleet_summary'],['$set'=>[
                'plate'=>$vehicle->plate_number,'active'=>$active,'due'=>$active && $state['due'],
                'blocked'=>$active && $state['blocked'],'messages'=>$state['messages'],'checked_at'=>$stamp]],['upsert'=>true]);
            if($active) $maintenance++;
        }
        foreach(SparePart::all() as $part) {
            $active=$part->is_active && (float)$part->quantity_in_stock <= (float)$part->reorder_level;
            $db->selectCollection('reorder_alerts')->updateOne(['spare_part_id'=>(string)$part->getKey()],['$set'=>[
                'sku'=>$part->sku,'active'=>$active,'balance'=>(float)$part->quantity_in_stock,
                'reorder_level'=>(float)$part->reorder_level,'checked_at'=>$stamp]],['upsert'=>true]);
            if($active) $reorder++;
        }
        return compact('maintenance','reorder');
    }
}
