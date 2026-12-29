<?php
namespace App\Services;
use App\Models\Tire;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Driver\Session;
class TireService
{
    public const POSITIONS = ['Front Left','Front Right','Rear Left','Rear Right','Rear Left Inner','Rear Right Inner','Spare'];
    public function change(Tire $model, array $input, User $actor): void
    {
        abort_unless($actor->is_active && in_array($actor->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true),403);
        $d = Validator::make($input, [
            'request_id'=>'required|uuid', 'action'=>'required|in:install,rotate,inspect,remove,retire',
            'vehicle_id'=>'nullable|regex:/^[a-f0-9]{24}$/i',
            'position'=>['nullable', \Illuminate\Validation\Rule::in(self::POSITIONS)],
            'odometer_km'=>'required|numeric|min:0|max:10000000',
            'tread_mm'=>'required|numeric|min:0|max:30',
            'service_cost'=>'required|numeric|min:0|max:1000000', 'notes'=>'nullable|string|max:1000',
        ])->validate();
        $d['odometer_km']=(float)$d['odometer_km']; $d['tread_mm']=(float)$d['tread_mm'];
        $d['service_cost']=round((float)$d['service_cost'],2);
        $hash = hash('sha256', json_encode([$d, (string)$model->getKey(), (string)$actor->getKey()]));
        $client = \App\Support\MongoConnection::client(config('database.connections.mongodb.dsn'),[],['typeMap'=>['root'=>'array','document'=>'array','array'=>'array']]);
        $db = $client->selectDatabase(config('database.connections.mongodb.database'));
        $tires = $db->selectCollection('tires'); $events=$db->selectCollection('tire_events'); $vehicles=$db->selectCollection('vehicles');
        $id = new ObjectId((string)$model->getKey()); $session=$client->startSession();
        try { \MongoDB\with_transaction($session, function(Session $session) use ($d,$hash,$tires,$events,$vehicles,$id,$actor) {
            $o=['session'=>$session];
            $oldEvent=$events->findOne(['request_id'=>$d['request_id']],$o);
            if ($oldEvent) {
                if ($oldEvent['request_hash'] !== $hash) $this->fail('Request token already used for different details.');
                return;
            }
            $t=$tires->findOne(['_id'=>$id],$o);
            if (!$t || $t['status']==='Retired') $this->fail('Tire is missing or retired.');
            if ($d['tread_mm'] > (float)$t['tread_mm']) $this->fail('Tread cannot increase on the same tire.');
            $action=$d['action']; $installed=$t['status']==='Installed';
            if (in_array($action,['rotate','remove'],true) && !$installed) $this->fail('Install this tire first.');
            if ($action==='install' && $installed) $this->fail('Remove the tire before installing it again.');
            if ($action==='retire' && $installed) $this->fail('Remove the tire before retiring it.');
            $vehicleId=$action==='install' ? ($d['vehicle_id'] ?? null) : ($t['vehicle_id'] ?? null);
            $stamp=new UTCDateTime(); $v=null; $cost=$d['service_cost'];
            if ($vehicleId) {
                $v=$vehicles->findOne(['_id'=>new ObjectId($vehicleId),'deleted_at'=>null],$o);
                if (!$v || $v['lifecycle_state']===Vehicle::LIFECYCLE_RETIRED) $this->fail('Choose a non-retired vehicle.');
                if ($d['odometer_km'] < (float)($v['odometer_km'] ?? 0)) $this->fail('Reading cannot be below current vehicle mileage.');
                // All tire-position mutations serialize on the vehicle document.
                $vehicles->updateOne(['_id'=>$v['_id']],['$inc'=>['tire_revision'=>1], '$max'=>['odometer_km'=>$d['odometer_km']]],$o);
            } elseif ($action==='install') $this->fail('Select a vehicle.');
            elseif ($cost>0) $this->fail('Service costs require an installed vehicle.');
            if ($installed && $d['odometer_km'] < (float)($t['last_odometer_km'] ?? 0)) $this->fail('Odometer cannot move backwards.');
            $replace=$d['tread_mm'] <= (float)$t['minimum_tread_mm'];
            $set=['tread_mm'=>$d['tread_mm'],'replacement_required'=>$replace,'updated_at'=>$stamp];
            $other=null;
            if (in_array($action,['install','rotate'],true)) {
                $position=$d['position'] ?? null;
                if (!$position) $this->fail('Choose a position.');
                if ($replace) $this->fail('Tire is at or below its replacement tread threshold.');
                $other=$tires->findOne(['vehicle_id'=>$vehicleId,'status'=>'Installed','position'=>$position,'_id'=>['$ne'=>$id]],$o);
                if ($action==='install' && $other) $this->fail('That vehicle position is occupied.');
                if ($action==='rotate' && $position===$t['position']) $this->fail('Choose a different position.');
                if ($other) {
                    if ($other['replacement_required'] ?? false) $this->fail('The tire in that position needs replacement.');
                    $tires->updateOne(['_id'=>$other['_id']],['$set'=>['position'=>$t['position'],'updated_at'=>$stamp]],$o);
                }
                $set += ['status'=>'Installed','vehicle_id'=>$vehicleId,'position'=>$position,'last_odometer_km'=>$d['odometer_km']];
                if ($action==='install') {
                    $set['installed_odometer_km']=$d['odometer_km'];
                    $set['installed_at']=$stamp;
                    if (!($t['purchase_posted'] ?? false)) { $cost+=(float)$t['purchase_cost']; $set['purchase_posted']=true; }
                }
            }
            if ($installed) $set['last_odometer_km']=$d['odometer_km'];
            if ($action==='remove') {
                $set += ['status'=>'Stored','vehicle_id'=>null,'position'=>null];
                $set['distance_km']=(float)($t['distance_km'] ?? 0)+max(0,$d['odometer_km']-(float)$t['installed_odometer_km']);
            }
            if ($action==='retire') $set['status']='Retired';
            $tires->updateOne(['_id'=>$id],['$set'=>$set],$o);
            if ($v && $cost>0) $vehicles->updateOne(['_id'=>$v['_id']],['$inc'=>['total_tire_cost'=>$cost]],$o);
            $events->insertOne(['request_id'=>$d['request_id'],'request_hash'=>$hash,'tire_id'=>(string)$id,
                'other_tire_id'=>$other ? (string)$other['_id'] : null,'serial'=>$t['serial'],'action'=>$action,
                'vehicle_id'=>$vehicleId,'position_before'=>$t['position'] ?? null,'position_after'=>array_key_exists('position',$set) ? $set['position'] : ($t['position'] ?? null),
                'odometer_km'=>$d['odometer_km'],'tread_mm'=>$d['tread_mm'],'posted_cost'=>$cost,
                'actor_id'=>(string)$actor->getKey(),'notes'=>$d['notes'] ?? null,'created_at'=>$stamp,'updated_at'=>$stamp],$o);
        }); } finally { $session->endSession(); }
    }
    private function fail(string $message): never { throw ValidationException::withMessages(['tire'=>$message]); }
}
