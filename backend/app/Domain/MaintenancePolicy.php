<?php
namespace App\Domain;

/** Pure rules: dates are Unix timestamps, mileage in kilometres. */
final class MaintenancePolicy
{
    public static function evaluate(array $v, int $now, float $ratio = .9, float $graceKm = 500, int $graceDays = 7): array
    {
        $warnings = []; $due = []; $blocked = [];
        if (isset($v['next_service_km'])) {
            $target = (float) $v['next_service_km'];
            $base = (float) ($v['last_service_km'] ?? 0);
            $odo = (float) ($v['odometer_km'] ?? 0);
            if ($target > $base) {
                if ($odo >= $base + ($target - $base) * $ratio) $warnings[] = 'Mileage service approaching';
                if ($odo >= $target) $due[] = 'Mileage service due';
                if ($odo > $target + $graceKm) $blocked[] = 'Mileage service grace exceeded';
            } else { $blocked[] = 'Invalid mileage schedule'; }
        }
        if (isset($v['next_service_at'])) {
            $target = (int) $v['next_service_at'];
            $base = (int) ($v['last_service_at'] ?? $target);
            if ($target <= $base) $blocked[] = 'Invalid time schedule';
            else {
                if ($now >= $base + ($target - $base) * $ratio) $warnings[] = 'Time service approaching';
                if ($now >= $target) $due[] = 'Time service due';
                if ($now > $target + $graceDays * 86400) $blocked[] = 'Time service grace exceeded';
            }
        }
        return ['warning' => count($warnings) > 0 || count($due) > 0 || count($blocked) > 0, 'due' => count($due) > 0,
            'blocked' => count($blocked) > 0, 'messages' => array_merge($blocked, $due, $warnings)];
    }
}
