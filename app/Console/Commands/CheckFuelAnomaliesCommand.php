<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\FuelLog;
use App\Services\FuelEfficiencyService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Batch-audits fuel logs whose efficiency metrics were never computed:
 * documents from seeders, imports or the base template's older field names.
 * Logs created through the UI are audited when saved, so this mostly catches
 * data that bypassed FuelEfficiencyService.
 *
 *   php artisan fleet:check-fuel-anomalies                  unaudited logs only
 *   php artisan fleet:check-fuel-anomalies --all            recompute everything (after changing tolerance/window)
 *   php artisan fleet:check-fuel-anomalies --vehicle=<id>   one vehicle
 *   php artisan fleet:check-fuel-anomalies --dry-run        report without saving
 */
class CheckFuelAnomaliesCommand extends Command
{
    protected $signature = 'fleet:check-fuel-anomalies
        {--vehicle= : Only audit this vehicle _id}
        {--all : Recompute every log, not only unaudited ones}
        {--dry-run : Show what would be flagged without saving}';

    protected $description = 'Compute fuel efficiency and flag consumption anomalies for unaudited fuel logs';

    public function handle(FuelEfficiencyService $fuel): int
    {
        $force  = (bool) $this->option('all');
        $dryRun = (bool) $this->option('dry-run');

        $vehicle = $this->option('vehicle');

        if ($vehicle !== null && ! preg_match('/^[a-f0-9]{24}$/i', $vehicle)) {
            $this->error('--vehicle must be a 24-character vehicle _id.');

            return self::INVALID;
        }

        $vehicleIds = $vehicle !== null ? [$vehicle] : $this->vehiclesToAudit($force);

        if ($vehicleIds === []) {
            $this->info('No unaudited fuel logs. Nothing to do.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%sAuditing %d vehicle(s): tolerance %.1f%%, moving average of %d fills.',
            $dryRun ? '[dry run] ' : '',
            count($vehicleIds),
            $fuel->tolerancePercent(),
            $fuel->window(),
        ));

        $audited = 0;
        $flagged = [];

        foreach ($vehicleIds as $vehicleId) {
            $result   = $fuel->auditVehicle($vehicleId, $force, $dryRun);
            $audited += $result['audited'];

            foreach ($result['newly_flagged'] as $log) {
                $flagged[] = $log;

                if (! $dryRun) {
                    AuditLog::record('fuel_log.anomaly_flagged', 'FuelLog', (string) $log->getKey(), null, [
                        'vehicle_id'            => $log->vehicle_id,
                        'efficiency_km_per_l'   => $log->efficiency_km_per_l,
                        'moving_avg_efficiency' => $log->moving_avg_efficiency,
                        'deviation_percent'     => $log->deviation_percent,
                        'reason'                => $log->anomaly_reason,
                        'source'                => $this->getName(),
                    ]);
                }
            }
        }

        if ($flagged !== []) {
            $this->table(
                ['Log', 'Vehicle', 'Logged at', 'km/L', 'Avg km/L', 'Deviation', 'Reason'],
                array_map(fn (FuelLog $log) => [
                    (string) $log->getKey(),
                    $log->vehicle_id,
                    $log->logged_at?->format('Y-m-d H:i') ?? '—',
                    $log->efficiency_km_per_l ?? '—',
                    $log->moving_avg_efficiency ?? '—',
                    $log->deviation_percent === null ? '—' : $log->deviation_percent.'%',
                    $log->anomaly_reason,
                ], $flagged),
            );
        }

        $this->info(sprintf(
            '%s%d log(s) %s, %d new anomaly(ies).',
            $dryRun ? '[dry run] ' : '',
            $audited,
            $dryRun ? 'would be audited' : 'audited',
            count($flagged),
        ));

        return self::SUCCESS;
    }

    /**
     * Vehicles with at least one unaudited log, or every vehicle with logs when $all.
     *
     * @return list<string>
     */
    private function vehiclesToAudit(bool $all): array
    {
        // audited_at: null matches both null and missing fields.
        $filter = $all ? [] : ['audited_at' => null];

        $ids = DB::connection('mongodb')->getCollection('fuel_logs')->distinct('vehicle_id', $filter);

        return array_values(array_unique(array_filter(array_map('strval', $ids))));
    }
}
