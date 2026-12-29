<?php
namespace App\Services;
use App\Models\Vehicle;
use App\Domain\MaintenancePolicy;
use Illuminate\Support\Collection;

class MaintenanceThresholdService
{
    public const MAX_CONCURRENT_WORK_ORDERS = 2;
    public function shouldBlockDispatch(Vehicle $vehicle): bool { return $this->evaluate($vehicle)['blocked']; }
    public function scanVehicle(Vehicle $vehicle): int
    {
        $state=$this->evaluate($vehicle);
        $active=$vehicle->lifecycle_state!==Vehicle::LIFECYCLE_RETIRED && $state['warning'];
        $db=\App\Support\MongoConnection::client()->selectDatabase(config('database.connections.mongodb.database'));
        $db->selectCollection('maintenance_alerts')->updateOne(
            ['vehicle_id'=>(string)$vehicle->getKey(),'rule_key'=>'fleet_summary'],
            ['$set'=>['plate'=>$vehicle->plate_number,'active'=>$active,'due'=>$active && $state['due'],
                'blocked'=>$active && $state['blocked'],'messages'=>$state['messages'],'checked_at'=>new \MongoDB\BSON\UTCDateTime()]],
            ['upsert'=>true]);
        return $active ? 1 : 0;
    }
    public function scanFleet(): array {
        $summary=app(FleetAlertService::class)->refresh();
        return ['vehicles_scanned'=>Vehicle::count(), 'alerts_active'=>$summary['maintenance']];
    }
    public function getApproachingVehicles(): Collection { return Vehicle::all()->filter(fn($v)=>$this->evaluate($v)['warning'] && !$this->evaluate($v)['due']); }

    public function evaluate(Vehicle $vehicle): array
    {
        return MaintenancePolicy::evaluate([
            'odometer_km' => $vehicle->odometer_km,
            'last_service_km' => $vehicle->last_service_km,
            'next_service_km' => $vehicle->next_service_km,
            'last_service_at' => ($vehicle->last_service_at ?? $vehicle->last_service_date)?->getTimestamp(),
            'next_service_at' => ($vehicle->next_service_at ?? $vehicle->next_service_date)?->getTimestamp(),
        ], now()->getTimestamp(), config('maintenance.warning_ratio', .9),
        config('maintenance.grace_km', 500), config('maintenance.grace_days', 7));
    }
    public function checkMileageThreshold(string $id): bool
    {
        $v = Vehicle::find($id);
        return $v && $v->next_service_km !== null && $v->odometer_km >= $v->next_service_km;
    }
    public function isApproachingThreshold(string $id): bool
    {
        $v = Vehicle::find($id);
        return $v && $this->evaluate($v)['warning'];
    }
    public function getOverdueVehicles(): Collection
    {
        return Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
            ->get()->filter(fn ($v) => $this->evaluate($v)['due'])->values();
    }
}
