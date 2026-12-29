<?php
/** Run from project root: php tests/fleet/integration.php
 * Creates a uniquely named temporary MongoDB database; never seeds the app database.
 */
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{User,Vehicle,SparePart,WorkOrder,StockMovement,Tire,TireEvent,Vendor,AuditLog};
use App\Services\{InventoryService,WorkOrderInventoryService,WorkOrderClosureService,TireService,VendorPerformanceService,WorkOrderCreationService,FleetAlertService};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\UTCDateTime;
$original=config('database.connections.mongodb.database');
$testDatabase='fleetcare_verify_'.bin2hex(random_bytes(6));
$client=\App\Support\MongoConnection::client(config('database.connections.mongodb.dsn'));
$hello=$client->selectDatabase('admin')->command(['hello'=>1])->toArray()[0];
if(empty($hello['setName'])) throw new RuntimeException('Verification requires a replica set.');
config(['database.connections.mongodb.database'=>$testDatabase]);
Illuminate\Support\Facades\DB::purge('mongodb');
$db=$client->selectDatabase($testDatabase);
$checks=0;
function expect($condition,$label) {global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$label);$checks++;echo "PASS $label\n";}
function invalid(callable $callback,$label) {try{$callback();}catch(ValidationException $e){expect(true,$label);return;}throw new RuntimeException('FAIL: '.$label.' accepted');}
try {
    $db->selectCollection('stock_movements')->createIndex(['movement_ref'=>1],['unique'=>true]);
    $db->selectCollection('tires')->createIndex(['serial'=>1],['unique'=>true]);
    $db->selectCollection('tire_events')->createIndex(['request_id'=>1],['unique'=>true]);
    $db->selectCollection('maintenance_alerts')->createIndex(['vehicle_id'=>1],['unique'=>true]);
    $db->selectCollection('reorder_alerts')->createIndex(['spare_part_id'=>1],['unique'=>true]);
    $actor=User::create(['name'=>'Verification manager','email'=>'verify@example.test','password'=>bcrypt(Str::random(32)),'role'=>'fleet_manager','is_active'=>true]);
    $vehicle=Vehicle::create(['plate_number'=>'VERIFY-001','lifecycle_state'=>Vehicle::LIFECYCLE_ACTIVE,'odometer_km'=>10000,'last_service_km'=>0,'next_service_km'=>10000]);
    $vendor=Vendor::create(['vendor_ref'=>'VERIFY-VENDOR','business_name'=>'Verification shop','is_active'=>true,'vendor_type'=>'repair_workshop']);
    $part=SparePart::create(['sku'=>'VERIFY-FILTER','name'=>'Verification filter','unit'=>'piece','category'=>'filter','reorder_level'=>5,'unit_cost'=>450,'is_active'=>true]);
    $receipt=['request_id'=>(string)Str::uuid(),'quantity'=>10,'unit_cost'=>450,'reference'=>'VERIFY-RECEIPT'];
    $first=app(InventoryService::class)->receive($part,$receipt,$actor);
    $repeat=app(InventoryService::class)->receive($part,$receipt,$actor);
    expect($first===$repeat && $part->fresh()->quantity_in_stock==10 && StockMovement::count()===1,'receipt replay posts once');
    $changed=$receipt;$changed['quantity']=11;
    invalid(fn()=>app(InventoryService::class)->receive($part,$changed,$actor),'changed receipt token rejected');
    $fraction=$receipt;$fraction['request_id']=(string)Str::uuid();$fraction['quantity']=.5;
    invalid(fn()=>app(InventoryService::class)->receive($part,$fraction,$actor),'fractional pieces rejected');
    $attributes=['vehicle_id'=>(string)$vehicle->getKey(),'vendor_id'=>(string)$vendor->getKey(),'scope'=>WorkOrder::SCOPE_PREVENTIVE,'description'=>'Verification order','status'=>WorkOrder::STATUS_APPROVED,'labor_cost'=>200,'cost'=>200,'estimated_cost'=>650,'parts_consumed'=>[],'requested_by'=>(string)$actor->getKey()];
    app(WorkOrderCreationService::class)->create($attributes);
    $order=WorkOrder::firstOrFail();
    app(WorkOrderCreationService::class)->create($attributes);
    invalid(fn()=>app(WorkOrderCreationService::class)->create($attributes),'open-order ceiling enforced');
    $issue=['request_id'=>(string)Str::uuid(),'spare_part_id'=>(string)$part->getKey(),'quantity'=>1];
    $move=app(WorkOrderInventoryService::class)->issue($order,$issue,$actor);
    app(WorkOrderInventoryService::class)->issue($order,$issue,$actor);
    expect($part->fresh()->quantity_in_stock==9 && $order->fresh()->cost==650 && count($order->fresh()->parts_consumed)===1,'issue replay posts once and uses catalog cost');
    $tooMany=$issue;$tooMany['request_id']=(string)Str::uuid();$tooMany['quantity']=100;
    invalid(fn()=>app(WorkOrderInventoryService::class)->issue($order,$tooMany,$actor),'insufficient stock rejected');
    expect($part->fresh()->quantity_in_stock==9 && $order->fresh()->cost==650,'rejected issue leaves stock and order unchanged');
    // Force a write error after stock is updated, proving transaction rollback.
    $db->selectCollection('stock_movements')->createIndex(['reference'=>1],['unique'=>true,'sparse'=>true]);
    $collision=$receipt;$collision['request_id']=(string)Str::uuid();
    $failed=false;
    try{app(InventoryService::class)->receive($part,$collision,$actor);}catch(MongoDB\Driver\Exception\BulkWriteException $e){$failed=true;}
    expect($failed && $part->fresh()->quantity_in_stock==9,'receipt insert failure rolls stock back');
    $db->selectCollection('stock_movements')->dropIndex('reference_1');
    $db->selectCollection('work_orders')->updateOne(['_id'=>new MongoDB\BSON\ObjectId((string)$order->getKey())],['$set'=>[
        'status'=>WorkOrder::STATUS_COMPLETED,'completed_date'=>new UTCDateTime(now()->startOfDay()),'scheduled_date'=>new UTCDateTime(now()->startOfDay()),'parts_reviewed_at'=>new UTCDateTime(),'odometer_at_service'=>10000,
    ]]);
    $closure=['closure_confirmed'=>1,'service_interval_km'=>10000,'service_interval_days'=>180];
    app(WorkOrderClosureService::class)->close($order,$closure,$actor);
    app(WorkOrderClosureService::class)->close($order,$closure,$actor);
    $v=$vehicle->fresh();
    expect($order->fresh()->status===WorkOrder::STATUS_CLOSED && $v->total_maintenance_cost==650,'closure posts cost once');
    expect($v->last_service_km==10000 && $v->next_service_km==20000 && $v->next_service_at!==null,'closure advances mileage and time schedules');
    expect(AuditLog::where('action','work_order.closed')->count()===1,'closure audit is not duplicated');
    invalid(fn()=>app(WorkOrderInventoryService::class)->issue($order,['request_id'=>(string)Str::uuid(),'spare_part_id'=>(string)$part->getKey(),'quantity'=>1],$actor),'closed order cannot consume more parts');
    $score=app(VendorPerformanceService::class)->calculate($vendor);
    // One closed + one approved assigned order gives completion 50, timeliness 100, invoice 100.
    expect(abs($score['overall_score']-85)<.01,'vendor score includes closed jobs and total estimate');
    $a=Tire::create(['serial'=>'VERIFY-A','brand'=>'Test','size'=>'Test','purchase_cost'=>5000,'tread_mm'=>8,'minimum_tread_mm'=>1.6,'status'=>'Stored','replacement_required'=>false,'purchase_posted'=>false]);
    $b=Tire::create(['serial'=>'VERIFY-B','brand'=>'Test','size'=>'Test','purchase_cost'=>5000,'tread_mm'=>8,'minimum_tread_mm'=>1.6,'status'=>'Stored','replacement_required'=>false,'purchase_posted'=>false]);
    $install=['request_id'=>(string)Str::uuid(),'action'=>'install','vehicle_id'=>(string)$vehicle->getKey(),'position'=>'Front Left','odometer_km'=>10000,'tread_mm'=>8,'service_cost'=>100];
    app(TireService::class)->change($a,$install,$actor);app(TireService::class)->change($a,$install,$actor);
    expect($vehicle->fresh()->total_tire_cost==5100 && TireEvent::count()===1,'tire install replay posts purchase once');
    $installB=$install;$installB['request_id']=(string)Str::uuid();
    invalid(fn()=>app(TireService::class)->change($b,$installB,$actor),'occupied tire position rejected');
    $installB['position']='Front Right';app(TireService::class)->change($b,$installB,$actor);
    $rotate=$install;$rotate['request_id']=(string)Str::uuid();$rotate['action']='rotate';$rotate['position']='Front Right';$rotate['service_cost']=0;
    app(TireService::class)->change($a,$rotate,$actor);
    expect($a->fresh()->position==='Front Right' && $b->fresh()->position==='Front Left','rotation swaps both tire positions');
    $inspect=$rotate;$inspect['request_id']=(string)Str::uuid();$inspect['action']='inspect';$inspect['tread_mm']=1.6;
    app(TireService::class)->change($a,$inspect,$actor);
    expect($a->fresh()->replacement_required,'replacement threshold inclusive');
    $moreTread=$inspect;$moreTread['request_id']=(string)Str::uuid();$moreTread['tread_mm']=3;
    invalid(fn()=>app(TireService::class)->change($a,$moreTread,$actor),'tread cannot increase');
    $remove=$inspect;$remove['request_id']=(string)Str::uuid();$remove['action']='remove';app(TireService::class)->change($a,$remove,$actor);
    expect($a->fresh()->status==='Stored' && $a->fresh()->vehicle_id===null,'tire removal frees slot');
    $retire=$remove;$retire['request_id']=(string)Str::uuid();$retire['action']='retire';app(TireService::class)->change($a,$retire,$actor);
    expect($a->fresh()->status==='Retired','removed tire can be retired');
    $install['request_id']=(string)Str::uuid();invalid(fn()=>app(TireService::class)->change($a,$install,$actor),'retired tire cannot be installed');
    app(FleetAlertService::class)->refresh();app(FleetAlertService::class)->refresh();
    expect($db->selectCollection('maintenance_alerts')->countDocuments()===1 && $db->selectCollection('reorder_alerts')->countDocuments()===1,'scheduled alerts deduplicated');
    // Verify both branch schemas converge before any application database is touched.
    $legacyTireId=new MongoDB\BSON\ObjectId();
    $db->selectCollection('tires')->insertOne(['_id'=>$legacyTireId,'serial_number'=>'LEGACY-TIRE','status'=>'In Stock','current_tread_mm'=>8,'min_tread_mm'=>3,'purchase_cost'=>1000]);
    $legacyPartId=new MongoDB\BSON\ObjectId();
    $db->selectCollection('spare_parts')->insertOne(['_id'=>$legacyPartId,'sku'=>'LEGACY-PART','name'=>'Imported filter','stock_quantity'=>7,'active'=>true,'unit'=>'piece','unit_cost'=>25,'reorder_level'=>2,'category'=>'Filter']);
    $legacyOrderId=new MongoDB\BSON\ObjectId();
    $db->selectCollection('work_orders')->insertOne(['_id'=>$legacyOrderId,'vehicle_id'=>(string)$vehicle->getKey(),
        'status'=>'Completed','scope'=>'Corrective','cost'=>450,'status_history'=>[],
        'completed_date'=>new UTCDateTime(now()->startOfDay()),'odometer_at_service'=>10000]);
    $db->selectCollection('vehicles')->updateOne(['_id'=>new MongoDB\BSON\ObjectId((string)$vehicle->getKey())],['$inc'=>['total_maintenance_cost'=>450]]);
    $alignment=require __DIR__.'/../../backend/database/migrations/2026_11_06_000001_align_merged_fleet_records.php';
    $alignment->up(); $alignment->up();
    expect(SparePart::findOrFail((string)$legacyPartId)->quantity_in_stock==7,'legacy stock balance preserved across repeated migration');
    expect(Tire::findOrFail((string)$legacyTireId)->serial==='LEGACY-TIRE','legacy tire serial migrated');
    expect(Tire::findOrFail((string)$legacyTireId)->status==='Stored','legacy stored tire state migrated');
    app(WorkOrderClosureService::class)->close(WorkOrder::findOrFail((string)$legacyOrderId),$closure,$actor);
    expect($vehicle->fresh()->total_maintenance_cost==1100,'legacy completed order closure does not post money twice');
    // Old snapshots can coexist with per-rule staging alert history.
    $db->selectCollection('maintenance_alerts')->dropIndex('vehicle_id_1');
    $db->selectCollection('maintenance_alerts')->insertOne(['vehicle_id'=>(string)$vehicle->getKey(),'rule_key'=>'mileage:10000','status'=>'Resolved']);
    foreach(glob(__DIR__.'/../../backend/database/migrations/*projukti_indexes.php') as $file) { $migration=require $file; $migration->up(); $migration->up(); }
    foreach(glob(__DIR__.'/../../backend/database/migrations/2026_11_09*.php') as $file) { $migration=require $file; $migration->up(); $migration->up(); }
    $migration=require __DIR__.'/../../backend/database/migrations/2026_11_14_000003_add_fleet_module_indexes.php'; $migration->up(); $migration->up();
    expect(true,'equivalent index names from both branches are reusable');
    app(FleetAlertService::class)->refresh();app(FleetAlertService::class)->refresh();
    expect($db->selectCollection('maintenance_alerts')->countDocuments(['rule_key'=>'fleet_summary'])===1,'summary alert does not overwrite legacy rule history');
    $fuel=app(App\Services\FuelEfficiencyService::class)->evaluate(1000,1100,10,[10]);
    expect(abs($fuel['efficiency_km_per_l']-10)<.001 && !$fuel['is_anomaly'],'teammate fuel efficiency evaluator retained');
    $trip=new App\Models\Trip(['status'=>App\Models\Trip::STATUS_SCHEDULED]);
    expect(app(App\Services\TripCostService::class)->allocationError($trip)!==null,'teammate expense eligibility retained');
    $db->selectCollection('fuel_logs')->insertOne(['vehicle_id'=>(string)$vehicle->getKey(),'liters'=>10,'cost'=>100,'logged_at'=>new UTCDateTime()]);
    $db->selectCollection('toll_expenses')->insertOne(['vehicle_id'=>(string)$vehicle->getKey(),'amount'=>35,'type'=>'toll','logged_at'=>new UTCDateTime()]);
    $request=Illuminate\Http\Request::create('/analytics/cost-per-km','GET',['from'=>now()->toDateString(),'to'=>now()->toDateString()]);
    $report=app(App\Http\Controllers\AnalyticsController::class)->costPerKm($request)->getData();
    $row=$report['summary']->first(fn($r)=>(string)$r['vehicle']->getKey()===(string)$vehicle->getKey());
    expect($row['maintenance_cost']==1100 && $row['tire_cost']==10200 && $row['road_cost']==35 && $row['total_fuel_cost']==100,'combined report keeps fuel toll maintenance and tire ledgers');
    expect($row['cost_per_km']===null,'combined report avoids division by zero');
    $finance=new User(['role'=>'finance','is_active'=>true]);
    $read=Illuminate\Http\Request::create('/inventory','GET');$read->setUserResolver(fn()=>$finance);
    $blocked=false; try { app(App\Http\Middleware\FleetOperations::class)->handle($read,fn()=>true); }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { $blocked=$e->getStatusCode()===403; }
    expect($blocked,'finance cannot open inventory');
    $policies=Illuminate\Http\Request::create('/insurance','GET');$policies->setUserResolver(fn()=>$finance);
    $policies->setRouteResolver(fn()=>app('router')->getRoutes()->match($policies));
    expect(app(App\Http\Middleware\FleetOperations::class)->handle($policies,fn()=>true)===true,'finance can read insurance');
    $write=Illuminate\Http\Request::create('/inventory','POST');$write->setUserResolver(fn()=>$finance);
    $denied=false;try {app(App\Http\Middleware\FleetOperations::class)->handle($write,fn()=>true);} catch(Symfony\Component\HttpKernel\Exception\HttpException $e) {$denied=$e->getStatusCode()===403;}
    expect($denied,'finance cannot mutate operational records');
    $staff=new User(['role'=>'maintenance_staff','is_active'=>true]);$write->setUserResolver(fn()=>$staff);
    expect(app(App\Http\Middleware\FleetOperations::class)->handle($write,fn()=>true)===true,'maintenance staff keeps operational access');
    $clientUser=new User(['role'=>'internal_client','is_active'=>true]);
    $read->setUserResolver(fn()=>$clientUser);
    $denied=false;try {app(App\Http\Middleware\RestrictClientPortal::class)->handle($read,fn()=>response('ok'));} catch(Symfony\Component\HttpKernel\Exception\HttpException $e) {$denied=$e->getStatusCode()===403;}
    expect($denied,'internal clients remain restricted to booking portal');
    echo "\nSUCCESS: $checks integration checks passed in $testDatabase.\n";
} finally {
    // Only this process's generated database is eligible for removal.
    if (str_starts_with($testDatabase, 'fleetcare_verify_') && $testDatabase !== $original) {
        try {
            $client->dropDatabase($testDatabase);
        } catch (MongoDB\Driver\Exception\CommandException $e) {
            // Atlas users without dbAdmin/dropDatabase cannot drop the temp DB itself;
            // fall back to dropping or clearing collections inside $testDatabase only.
            $cleaned = 0;
            try {
                foreach ($db->listCollections() as $collectionInfo) {
                    $colName = $collectionInfo->getName();
                    try {
                        $db->dropCollection($colName);
                        $cleaned++;
                    } catch (Throwable) {
                        $db->selectCollection($colName)->deleteMany([]);
                        $cleaned++;
                    }
                }
            } catch (Throwable) {
                // Ignore if listing collections is also restricted.
            }
            fwrite(STDERR, "NOTE: dropDatabase denied on {$testDatabase} ({$e->getMessage()}); cleaned {$cleaned} temporary collection(s) instead.\n");
        }
    }
    config(['database.connections.mongodb.database'=>$original]);
    Illuminate\Support\Facades\DB::purge('mongodb');
}
