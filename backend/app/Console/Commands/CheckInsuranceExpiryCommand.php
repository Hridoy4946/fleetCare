<?php

namespace App\Console\Commands;

use App\Services\InsuranceExpiryService;
use Illuminate\Console\Command;

/**
 * Feature 15 — Insurance Policy & Expiry Notification Pipeline
 *
 * Scheduled daily to scan all insurance_policies and send deduplicated
 * expiry reminders at the configured threshold windows.
 */
class CheckInsuranceExpiryCommand extends Command
{
    protected $signature = 'fleet:check-insurance-expiry
                            {--dry-run : Print what would be sent without updating records}';

    protected $description = 'Scan insurance policies and dispatch deduplicated expiry notifications';

    public function handle(InsuranceExpiryService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->line('<fg=yellow>[DRY-RUN] No records will be updated.</>');
        }

        $result = $service->scanAndNotify($dryRun);

        $this->info(sprintf(
            'Scanned: %d | Alerts sent: %d | Expired: %d | Duplicates skipped: %d',
            $result['scanned'],
            $result['alerts_sent'],
            $result['expired'],
            $result['skipped_duplicate'],
        ));

        if ($this->getOutput()->isVerbose() && ! empty($result['details'])) {
            $this->table(
                ['Vehicle', 'Policy Type', 'Policy Number', 'Days Remaining', 'Window'],
                array_map(fn ($d) => [
                    $d['plate_number'] ?? $d['vehicle_id'],
                    $d['policy_type'],
                    $d['policy_number'],
                    $d['days_remaining'] ?? 'expired',
                    $d['window'],
                ], $result['details'])
            );
        }

        return self::SUCCESS;
    }
}
