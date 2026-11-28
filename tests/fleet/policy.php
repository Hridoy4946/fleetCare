<?php
require_once is_file('/policy.php') ? '/policy.php' : __DIR__.'/../../backend/app/Domain/MaintenancePolicy.php';
use App\Domain\MaintenancePolicy as P;
$checks=0;
function check($condition,$label) { global $checks; if(!$condition) throw new RuntimeException('FAIL: '.$label); $checks++; }
$base=['last_service_km'=>40000,'next_service_km'=>50000,'odometer_km'=>48999];
check(!P::evaluate($base,0)['warning'],'below 90 percent');
$base['odometer_km']=49000; check(P::evaluate($base,0)['warning'],'90 percent boundary');
check(!P::evaluate($base,0)['due'],'warning before due');
$base['odometer_km']=50000;check(P::evaluate($base,0)['due'],'due boundary');
check(!P::evaluate($base,0)['blocked'],'grace allowed');
$base['odometer_km']=50500; check(!P::evaluate($base,0)['blocked'],'grace inclusive');
$base['odometer_km']=50500.1;check(P::evaluate($base,0)['blocked'],'beyond grace blocked');
$dates=['last_service_at'=>1000000,'next_service_at'=>2000000];
check(!P::evaluate($dates,1899999)['warning'],'date below 90 percent');
check(P::evaluate($dates,1900000)['warning'],'date warning boundary');
check(P::evaluate($dates,2000000)['due'],'date due boundary');
check(!P::evaluate($dates,2000000+7*86400)['blocked'],'date grace inclusive');
check(P::evaluate($dates,2000001+7*86400)['blocked'],'date beyond grace');
check(!P::evaluate([],0)['warning'],'unconfigured schedule no invented warning');
check(P::evaluate(['last_service_km'=>100,'next_service_km'=>90],0)['blocked'],'invalid schedule blocks');
check(P::evaluate(['odometer_km'=>0]+$dates,3000000)['blocked'],'time alone can block');
echo "Maintenance policy: $checks checks passed.\n";
