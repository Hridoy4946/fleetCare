<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Tire;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TireService
{
    public function install(Tire $tire, Vehicle $vehicle, string $position): void
    {
        DB::connection('mongodb')->transaction(function () use ($tire, $vehicle, $position): void {
            $tire->refresh();
            if ($tire->status !== Tire::STATUS_IN_STOCK) {
                throw ValidationException::withMessages(['tire' => 'Only a stock tire can be installed.']);
            }
            $this->assertPositionAvailable((string) $vehicle->getKey(), $position);
            $history = $tire->rotation_history ?? [];
            $history[] = ['event' => 'installed', 'vehicle_id' => (string) $vehicle->getKey(), 'to' => $position, 'at' => now()->toIso8601String(), 'odometer_km' => (float) $vehicle->odometer_km];
            $tire->update([
                'status' => Tire::STATUS_INSTALLED, 'vehicle_id' => (string) $vehicle->getKey(), 'position' => $position,
                'installed_at' => now(), 'installed_odometer_km' => (float) $vehicle->odometer_km, 'rotation_history' => $history,
            ]);
            AuditLog::record('tire.installed', 'Tire', (string) $tire->getKey(), null, ['vehicle_id' => (string) $vehicle->getKey(), 'position' => $position]);
        });
    }

    public function rotate(Tire $tire, string $position): void
    {
        DB::connection('mongodb')->transaction(function () use ($tire, $position): void {
            $tire->refresh();
            if ($tire->status !== Tire::STATUS_INSTALLED || ! $tire->vehicle_id) {
                throw ValidationException::withMessages(['tire' => 'Only installed tires can be rotated.']);
            }
            if ($tire->position === $position) {
                throw ValidationException::withMessages(['position' => 'Choose a different position.']);
            }
            $old = $tire->position;
            $other = Tire::where('vehicle_id', $tire->vehicle_id)->where('position', $position)
                ->where('status', Tire::STATUS_INSTALLED)->first();
            $vehicle = Vehicle::findOrFail($tire->vehicle_id);
            if ($other) {
                // Real tire rotations often swap occupied positions; update both records atomically.
                $otherHistory = $other->rotation_history ?? [];
                $otherHistory[] = ['event' => 'rotated', 'vehicle_id' => $other->vehicle_id, 'from' => $position,
                    'to' => $old, 'at' => now()->toIso8601String(), 'odometer_km' => (float) $vehicle->odometer_km];
                $other->update(['position' => $old, 'rotation_history' => $otherHistory]);
                AuditLog::record('tire.rotated', 'Tire', (string) $other->getKey(), ['position' => $position], ['position' => $old]);
            }
            $history = $tire->rotation_history ?? [];
            $history[] = ['event' => 'rotated', 'vehicle_id' => $tire->vehicle_id, 'from' => $old, 'to' => $position, 'at' => now()->toIso8601String(), 'odometer_km' => (float) $vehicle->odometer_km];
            $tire->update(['position' => $position, 'rotation_history' => $history]);
            AuditLog::record('tire.rotated', 'Tire', (string) $tire->getKey(), ['position' => $old], ['position' => $position]);
        });
    }

    public function recordTread(Tire $tire, float $depth, ?string $notes = null): void
    {
        if ($tire->status === Tire::STATUS_RETIRED) {
            throw ValidationException::withMessages(['tire' => 'Cannot add readings to a retired tire.']);
        }
        $readings = $tire->tread_history ?? [];
        $readings[] = ['depth_mm' => $depth, 'at' => now()->toIso8601String(), 'notes' => $notes,
            'vehicle_id' => $tire->vehicle_id, 'odometer_km' => $tire->vehicle_id ? (float) (Vehicle::find($tire->vehicle_id)?->odometer_km ?? 0) : null];
        $tire->update(['current_tread_mm' => $depth, 'tread_history' => $readings, 'replacement_required' => $depth < (float) $tire->min_tread_mm]);
        AuditLog::record('tire.tread_recorded', 'Tire', (string) $tire->getKey(), null, ['depth_mm' => $depth, 'replacement_required' => $tire->replacement_required]);
    }

    public function retire(Tire $tire, string $reason): void
    {
        DB::connection('mongodb')->transaction(function () use ($tire, $reason): void {
            $tire->refresh();
            if ($tire->status === Tire::STATUS_RETIRED) {
                throw ValidationException::withMessages(['tire' => 'Tire already retired.']);
            }
            $vehicleId = $tire->vehicle_id;
            $history = $tire->rotation_history ?? [];
            $history[] = ['event' => 'retired', 'vehicle_id' => $vehicleId, 'from' => $tire->position, 'reason' => $reason, 'at' => now()->toIso8601String()];
            $tire->update(['status' => Tire::STATUS_RETIRED, 'position' => null, 'retired_at' => now(), 'rotation_history' => $history]);
            // One-time tire cost allocation to the vehicle's maintenance ledger.
            if ($vehicleId) {
                Vehicle::where('_id', $vehicleId)->increment('maintenance_cost_total', (float) $tire->purchase_cost);
            }
            AuditLog::record('tire.retired', 'Tire', (string) $tire->getKey(), null, ['vehicle_id' => $vehicleId, 'reason' => $reason, 'allocated_cost' => (float) $tire->purchase_cost]);
        });
    }

    private function assertPositionAvailable(string $vehicleId, string $position): void
    {
        if (Tire::where('vehicle_id', $vehicleId)->where('position', $position)->where('status', Tire::STATUS_INSTALLED)->exists()) {
            throw ValidationException::withMessages(['position' => "{$position} is already occupied. Retire/rotate the existing tire first."]);
        }
    }
}
