<?php
namespace App\Services;
use App\Models\Vehicle;
use App\Domain\MaintenancePolicy;
use Illuminate\Support\Collection;

class MaintenanceThresholdService
{
    public function evaluate(Vehicle $vehicle): array
    {
        return MaintenancePolicy::evaluate([
            'odometer_km' => $vehicle->odometer_km,
            'last_service_km' => $vehicle->last_service_km,
            'next_service_km' => $vehicle->next_service_km,
            'last_service_at' => $vehicle->last_service_at?->getTimestamp(),
            'next_service_at' => $vehicle->next_service_at?->getTimestamp(),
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
