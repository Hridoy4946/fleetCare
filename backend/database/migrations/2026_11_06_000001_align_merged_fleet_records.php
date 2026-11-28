<?php
use Illuminate\Database\Migrations\Migration;
use App\Support\MongoConnection;

return new class extends Migration {
    /** Add canonical fields without deleting original records or ledger history. */
    public function up(): void {
        $db=MongoConnection::client(null,[],['typeMap'=>['root'=>'array','document'=>'array','array'=>'array']])
            ->selectDatabase(config('database.connections.mongodb.database'));
        $copy=function(string $name, callable $convert) use($db): void {
            $collection=$db->selectCollection($name);
            foreach($collection->find() as $record) {
                $fields=$convert($record);
                if($fields) $collection->updateOne(['_id'=>$record['_id']],['$set'=>$fields]);
            }
        };
        $copy('vendors', function($v) {
            $new=[];
            if(!isset($v['business_name'])) $new['business_name']=$v['name'] ?? 'Imported vendor';
            if(!isset($v['vendor_ref'])) $new['vendor_ref']='LEGACY-'.(string)$v['_id'];
            if(!isset($v['vendor_type'])) $new['vendor_type']=match($v['category'] ?? '') {
                'Spare Parts Supplier','Tire Supplier'=>'spare_parts_supplier','Body Shop'=>'body_shop',default=>'repair_workshop'};
            if(!isset($v['is_active'])) $new['is_active']=$v['active'] ?? true;
            return $new;
        });
        $copy('spare_parts', function($p) {
            $new=[];
            if(!isset($p['quantity_in_stock'])) $new['quantity_in_stock']=(float)($p['stock_quantity'] ?? 0);
            if(!isset($p['is_active'])) $new['is_active']=$p['active'] ?? true;
            if(isset($p['category'])) $new['category']=strtolower($p['category']);
            return $new;
        });
        $copy('stock_movements', function($m) {
            if(isset($m['movement_ref'])) return [];
            return ['movement_ref'=>'LEGACY-'.(string)$m['_id'],
                'type'=>($m['movement_type'] ?? '')==='receipt'?'receipt':'issue',
                'quantity'=>abs((float)($m['quantity_delta'] ?? 0)),
                'balance_before'=>(float)($m['quantity_before'] ?? 0),'balance_after'=>(float)($m['quantity_after'] ?? 0),
                'work_order_id'=>$m['reference_id'] ?? null,'reference'=>$m['reference_id'] ?? 'Legacy movement',
                'occurred_at'=>$m['created_at'] ?? null];
        });
        $copy('tires', function($t) {
            $new=[];
            if(!isset($t['serial'])) $new['serial']=$t['serial_number'] ?? 'LEGACY-'.(string)$t['_id'];
            if(!isset($t['serial_number'])) $new['serial_number']=$t['serial'] ?? $new['serial'];
            if(!isset($t['tread_mm'])) $new['tread_mm']=(float)($t['current_tread_mm'] ?? 0);
            if(!isset($t['minimum_tread_mm'])) $new['minimum_tread_mm']=(float)($t['min_tread_mm'] ?? 1.6);
            if(($t['status'] ?? '')==='In Stock') $new['status']='Stored';
            // Retired staging tires already posted their purchase into the old cost ledger.
            if(!isset($t['purchase_posted'])) $new['purchase_posted']=($t['status'] ?? '')==='Retired';
            $new['replacement_required']=($new['tread_mm'] ?? $t['tread_mm'])<=($new['minimum_tread_mm'] ?? $t['minimum_tread_mm']);
            return $new;
        });
        $copy('vehicles', function($v) {
            $new=[];
            foreach(['last_service_date'=>'last_service_at','next_service_date'=>'next_service_at','maintenance_cost_total'=>'total_maintenance_cost'] as $old=>$field) {
                if(!isset($v[$field]) && isset($v[$old])) $new[$field]=$v[$old];
            }
            return $new;
        });
        $copy('work_orders', function($w) {
            $new=[];
            if(($w['status'] ?? '')==='Open') $new['status']='Pending Approval';
            // Staging completion posted money before closure; never post it a second time.
            if(isset($w['status_history']) && !isset($w['parts_reviewed_at'])
                && in_array($w['status'] ?? '',['Completed','Closed'],true)) {
                $new['legacy_cost_posted']=true;
                $new['parts_reviewed_at']=$w['completed_date'] ?? $w['updated_at'] ?? null;
                $new['posted_cost']=(float)($w['cost'] ?? 0);
                $new['cost_posted_at']=$w['completed_date'] ?? $w['updated_at'] ?? null;
            }
            return $new;
        });
        $copy('maintenance_alerts', function($a) {
            return !isset($a['rule_key']) ? ['rule_key'=>'fleet_summary'] : [];
        });
        $copy('fuel_logs', function($f) {
            $new=[];
            foreach(['litres_filled'=>'liters','total_cost'=>'cost','filled_at'=>'logged_at','odometer_km'=>'odometer'] as $old=>$field) {
                if(!isset($f[$field]) && isset($f[$old])) $new[$field]=$f[$old];
            }
            return $new;
        });
    }
    public function down(): void { /* Original fields are deliberately retained. */ }
};
