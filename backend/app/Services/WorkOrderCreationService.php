<?php
namespace App\Services;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Validation\ValidationException;
use MongoDB\Client;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
class WorkOrderCreationService {
    public function create(array $attributes): void {
        $client=\App\Support\MongoConnection::client(config('database.connections.mongodb.dsn'));
        $db=$client->selectDatabase(config('database.connections.mongodb.database'));
        $session=$client->startSession();
        try { \MongoDB\with_transaction($session,function($session) use($db,$attributes) {
            $o=['session'=>$session];$vehicles=$db->selectCollection('vehicles');$orders=$db->selectCollection('work_orders');
            $v=$vehicles->findOne(['_id'=>new ObjectId($attributes['vehicle_id']),'deleted_at'=>null],$o);
            if(!$v || !in_array($v['lifecycle_state'],[Vehicle::LIFECYCLE_ACTIVE,Vehicle::LIFECYCLE_IN_MAINTENANCE],true))
                throw ValidationException::withMessages(['vehicle_id'=>'Choose an active or in-maintenance vehicle.']);
            $open=$orders->countDocuments(['vehicle_id'=>$attributes['vehicle_id'],'deleted_at'=>null,'status'=>['$nin'=>[WorkOrder::STATUS_CLOSED,WorkOrder::STATUS_REJECTED,WorkOrder::STATUS_CANCELLED]]],$o);
            if($open >= (int)config('maintenance.max_open_orders',2)) throw ValidationException::withMessages(['vehicle_id'=>'Close an existing order before creating another for this vehicle.']);
            // Concurrent creations contend on this document and retry the count.
            $vehicles->updateOne(['_id'=>$v['_id']],['$inc'=>['maintenance_revision'=>1]],$o);
            $record=(new WorkOrder($attributes))->getAttributes();
            $record['created_at']=$record['updated_at']=new UTCDateTime();
            $orders->insertOne($record,$o);
        }); } finally {$session->endSession();}
    }
}
