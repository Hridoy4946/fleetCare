<?php

namespace App\Console\Commands;

use App\Models\KnowledgeChunk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Sprint 4 — Read-Only RAG Assistant Knowledge Indexer
 *
 * Reads core FleetCare documentation and curated domain/RBAC summaries,
 * tags every chunk with strict allowed_roles matching FleetOperations.php
 * and RestrictClientPortal.php, optionally computes embeddings when an API
 * key is configured, and upserts idempotently into `knowledge_chunks`.
 */
class ReindexAssistantKnowledge extends Command
{
    protected $signature = 'assistant:reindex
                            {--no-embeddings : Skip embedding API calls even if a key is configured}';

    protected $description = 'Idempotently index FleetCare documentation into MongoDB knowledge_chunks for the role-aware assistant';

    public function handle(): int
    {
        $chunks = $this->buildChunks();
        $apiKey = trim((string) env('ASSISTANT_OPENAI_API_KEY', ''));
        $useEmbeddings = $apiKey !== '' && ! $this->option('no-embeddings');
        $embeddingModel = (string) env('ASSISTANT_EMBEDDING_MODEL', 'text-embedding-3-small');

        $upserted = 0;
        $embedded = 0;
        $activeIds = [];

        foreach ($chunks as $chunk) {
            $activeIds[] = $chunk['chunk_id'];
            $embedding = null;

            if ($useEmbeddings) {
                $embedding = $this->fetchEmbedding($chunk['section']."\n".$chunk['content'], $apiKey, $embeddingModel);
                if (is_array($embedding)) {
                    $embedded++;
                }
            }

            $payload = [
                'source'        => $chunk['source'],
                'section'       => $chunk['section'],
                'content'       => $chunk['content'],
                'allowed_roles' => array_values(array_unique($chunk['allowed_roles'])),
                'keywords'      => $this->extractKeywords($chunk['section'].' '.$chunk['content']),
            ];

            if ($embedding !== null) {
                $payload['embedding'] = $embedding;
            }

            KnowledgeChunk::updateOrCreate(
                ['chunk_id' => $chunk['chunk_id']],
                $payload
            );
            $upserted++;
        }

        // Prune stale chunks removed from the source set so re-indexing stays clean
        $pruned = KnowledgeChunk::whereNotIn('chunk_id', $activeIds)->delete();

        $mode = $useEmbeddings
            ? sprintf('embeddings enabled (%d/%d embedded)', $embedded, $upserted)
            : 'keyword-fallback mode (no embedding API key configured)';

        $this->info(sprintf(
            'Reindexed %d knowledge chunks | pruned %d stale | %s',
            $upserted,
            (int) $pruned,
            $mode
        ));

        return self::SUCCESS;
    }

    /**
     * Curated, strictly RBAC-tagged chunks derived from core docs and domain code.
     *
     * @return array<int, array{chunk_id: string, source: string, section: string, content: string, allowed_roles: array<string>}>
     */
    protected function buildChunks(): array
    {
        $allOpsWrite = ['fleet_manager', 'manager', 'admin'];
        $staffAll = ['super_admin', 'fleet_manager', 'manager', 'admin'];
        $maintenanceAndOps = ['fleet_manager', 'maintenance_staff', 'manager', 'admin'];
        $clients = ['client', 'internal_client'];

        $chunks = [
            // --- Client Portal (strictly scoped) ---
            [
                'chunk_id'      => 'client-bookings-overview',
                'source'        => 'ClientBookingPortal',
                'section'       => 'My Transport Bookings & Status Tracking',
                'content'       => 'Client accounts are scoped strictly to the /bookings portal and /profile. You can submit a new transport request with pickup location, dropoff location, load size, passenger count, requested start/end time, and purpose. Live tracking statuses move through Pending, Approved, Assigned (reflecting Scheduled, In Transit, Delivered, or Failed from the linked trip), Rejected, or Cancelled.',
                'allowed_roles' => array_merge($clients, $allOpsWrite),
            ],
            [
                'chunk_id'      => 'client-bookings-cancel',
                'source'        => 'ClientBookingPortal',
                'section'       => 'Checking and Cancelling a Booking',
                'content'       => 'To check your booking status, open My Transport Bookings (/bookings) and click any request to view its full status history and assigned trip tracking. Pending requests can be cancelled directly from the booking detail view if no trip has been completed.',
                'allowed_roles' => $clients,
            ],

            // --- Finance (strictly read-only framing — zero write instructions) ---
            [
                'chunk_id'      => 'finance-cost-per-km',
                'source'        => 'Analytics & Cost Reporting',
                'section'       => 'Cost per KM Overview (Read-Only)',
                'content'       => 'Finance accounts land on /analytics/cost-per-km and have read-only access to fleet Cost per KM reports, combining fuel, toll, maintenance, and tire costs against distance travelled. Use the date and vehicle filters to inspect spend without modifying records.',
                'allowed_roles' => ['finance'],
            ],
            [
                'chunk_id'      => 'finance-insurance-readonly',
                'source'        => 'FleetOperations RBAC Summary',
                'section'       => 'Insurance Policies (Read-Only Access)',
                'content'       => 'Finance accounts have read-only access to Insurance Policies (/insurance) and individual policy detail pages (/insurance/{id}) to monitor coverage amounts, premiums, expiry dates, and alert windows (30, 15, 7, 1 day, and expired). Creating, editing, renewing, or deleting policies is restricted to operational staff and blocked with HTTP 403.',
                'allowed_roles' => ['finance'],
            ],
            [
                'chunk_id'      => 'staff-readonly-analytics',
                'source'        => 'AnalyticsController.php',
                'section'       => 'Read-Only Analytics & Oversight Reports',
                'content'       => 'Under Analytics, you can inspect the Fleet Dashboard (/analytics), Cost per KM (/analytics/cost-per-km combining fuel, toll, maintenance, and tire costs), Fuel Efficiency (/analytics/fuel-efficiency), Department Costs (/analytics/department-costs), Expiry Alerts (/analytics/expiry-alerts), and Insurance Policies (/insurance). Super Admin access is strictly read-only across all views and cannot create, edit, renew, or delete records.',
                'allowed_roles' => $staffAll,
            ],

            // --- Driver (trips, fuel, incidents, shifts, scorecard) ---
            [
                'chunk_id'      => 'driver-trips-and-shifts',
                'source'        => 'Sprint 3 Feature Notes',
                'section'       => 'Driver Trips & Shift Attendance',
                'content'       => 'Driver accounts land on /trips to view assigned journeys and live tracking statuses. Use Driver Shifts (/driver-shifts) to check in once a scheduled duty starts and check out when completed; early check-in is blocked and late duties automatically track overtime minutes. Drivers cannot access /dashboard, /vehicles, /drivers, /insurance, or /audit-logs.',
                'allowed_roles' => array_merge(['driver'], $allOpsWrite),
            ],
            [
                'chunk_id'      => 'driver-fuel-and-incidents',
                'source'        => 'Sprint 3 Feature Notes',
                'section'       => 'Logging Fuel, Tolls & Incidents',
                'content'       => 'Drivers can view and submit fuel logs (/fuel-logs and /fleet/fuel-logs), record toll and parking expenses (/fleet/toll-expenses), report safety incidents with optional photo proof (/fleet/incidents), and review their personal safety scorecard (/fleet/driver-scores). Anomaly detection flags refuels whose km/L deviates sharply from the vehicle baseline.',
                'allowed_roles' => array_merge(['driver'], $allOpsWrite),
            ],

            // --- Maintenance & Insurance (operational) ---
            [
                'chunk_id'      => 'maintenance-policy-thresholds',
                'source'        => 'MaintenancePolicy.php',
                'section'       => 'Maintenance Thresholds & Grace Rules',
                'content'       => 'MaintenancePolicy::evaluate() uses three default thresholds: warning ratio 0.90 (90% of interval triggers "Mileage service approaching" or "Time service approaching"), mileage grace 500 km (exceeding next_service_km + 500 km flags "Mileage service grace exceeded" and blocks dispatch), and time grace 7 days (exceeding next_service_at + 7 days flags "Time service grace exceeded"). Invalid schedules (target <= base) also block dispatch.',
                'allowed_roles' => array_merge($maintenanceAndOps, ['super_admin']),
            ],
            [
                'chunk_id'      => 'maintenance-work-orders-and-tires',
                'source'        => 'Sprint 3 Feature Notes',
                'section'       => 'Work Orders, Spare Parts & Tire Tracking',
                'content'       => 'Maintenance Staff and Fleet Managers manage work orders (/maintenance), vendor directory (/vendors), spare parts inventory (/inventory), reorder alerts (/inventory-reorder), warehouse ledger (/inventory-ledger), maintenance alerts (/maintenance-alerts), and tire tread tracking (/tires). Issuing parts decrements stock atomically and closing a work order posts cost once while advancing service schedules.',
                'allowed_roles' => array_merge($maintenanceAndOps, ['super_admin']),
            ],
            [
                'chunk_id'      => 'insurance-pipeline-ops',
                'source'        => 'InsuranceExpiryService.php',
                'section'       => 'Insurance, Fitness & Tax Token Pipeline',
                'content'       => 'Feature 15 tracks Insurance Policies, Fitness Certificates, and Tax Tokens under /insurance. Deduplicated expiry alerts trigger at 30, 15, 7, 1 day, and expired windows via `php artisan fleet:check-insurance-expiry`. Operational roles (fleet_manager, maintenance_staff, manager, admin) can create, edit, renew, and delete policies; super_admin and finance are read-only.',
                'allowed_roles' => $maintenanceAndOps,
            ],

            // --- Dispatch Eligibility & Waybills ---
            [
                'chunk_id'      => 'dispatch-blocking-rules',
                'source'        => 'DispatchService.php',
                'section'       => 'Why a Vehicle or Driver Can Be Blocked from Dispatch',
                'content'       => 'DispatchService::canDispatch() enforces 11 blocking checks: (1) vehicle exists and lifecycle state is Active, (2) maintenance is not overdue beyond grace limits, (3) no assigned or in-progress repair work order, (4) no installed tire marked for replacement, (5) no active or scheduled trip on the vehicle, (6) vehicle insurance is not expired, (7) vehicle road registration is not expired, (8) driver exists and is Active, (9) driver license is not expired, (10) driver medical clearance is not expired, and (11) driver has no other in-progress trip. During dispatch(), future departure/arrival windows and driver shift/rest conflicts are also validated.',
                'allowed_roles' => array_merge($staffAll, ['maintenance_staff']),
            ],
            [
                'chunk_id'      => 'waybill-pdf-generation',
                'source'        => 'WaybillController.php',
                'section'       => 'DomPDF Waybill Download Rules',
                'content'       => 'Waybill PDFs (WB-...) are generated via DomPDF when a trip is dispatched. Authorized roles are fleet_manager, super_admin, finance, and the trip\'s assigned driver. Cancelled trips or historical seeded trips without a stored PDF return HTTP 409.',
                'allowed_roles' => array_merge($staffAll, ['finance', 'driver']),
            ],

            // --- Bulk CSV Imports ---
            [
                'chunk_id'      => 'csv-import-rules',
                'source'        => 'BulkFleetImportService.php',
                'section'       => 'CSV Bulk Import Rules & Dry-Run Mode',
                'content'       => 'Under /imports, only UTF-8 .csv files are accepted (.xlsx/.xls are rejected). Templates for vehicles and drivers can be downloaded from /imports/template. Validation catches missing required columns (e.g., plate_number, engine_number, employee_id, NID), invalid enum values (vehicle_type, fuel_type, blood_group, license_class), negative odometer_km, within-file duplicates, and database duplicates. Check Dry Run to validate without persisting records. CSV uploads are restricted to operational write roles.',
                'allowed_roles' => array_merge($maintenanceAndOps, ['super_admin']),
            ],

            // --- RBAC & Audit Logs ---
            [
                'chunk_id'      => 'rbac-summary-matrix',
                'source'        => 'FleetOperations.php',
                'section'       => 'Role-Based Access Control (RBAC) Summary',
                'content'       => 'FleetOperations grants write access to fleet_manager, maintenance_staff, manager, and admin. super_admin and finance have read-only access on safe HTTP methods outside write forms (vehicles.create/edit, drivers.create/edit, maintenance.create, insurance.create/edit/renew.form). RestrictClientPortal limits client and internal_client strictly to bookings, profile, and notifications.',
                'allowed_roles' => $staffAll,
            ],
            [
                'chunk_id'      => 'audit-logs-overview',
                'source'        => 'AuditLogController.php',
                'section'       => 'Immutable Audit Trail & Exports',
                'content'       => 'Audit Logs (/audit-logs) are restricted to super_admin and fleet_manager. Entries are immutable (no update or destroy routes exist) and capture actor_id, actor_name, actor_role, timestamp, before/after state diffs, and dispatch blocks. Records can be filtered and exported as CSV or JSON.',
                'allowed_roles' => $staffAll,
            ],
        ];

        // Also ingest high-level README sections for managers & super_admin only
        $readmePath = base_path('README.md');
        if (is_file($readmePath)) {
            $readme = (string) file_get_contents($readmePath);
            $sections = preg_split('/\n(?=##\s+)/', $readme) ?: [];
            $i = 0;
            foreach ($sections as $raw) {
                $raw = trim($raw);
                if ($raw === '' || strlen($raw) < 40) {
                    continue;
                }
                $lines = preg_split('/\r?\n/', $raw) ?: [];
                $heading = trim(ltrim((string) ($lines[0] ?? 'README'), '# '));
                // Skip huge ASCII directory trees, tables, and duplicate meta sections
                if (stripos($heading, 'Repository Structure') !== false
                    || stripos($heading, 'Named Routes') !== false
                    || stripos($heading, 'Group Members') !== false
                    || stripos($heading, 'Project Information') !== false
                    || stripos($heading, 'Team Work Distribution') !== false
                    || stripos($heading, 'Class Diagram') !== false) {
                    continue;
                }
                $body = trim(implode("\n", array_slice($lines, 1)));
                if ($body === '') {
                    continue;
                }
                // Strip code fences, horizontal rules, and markdown tables at index time
                $body = (string) preg_replace('/```[\s\S]*?```/', '', $body);
                $body = (string) preg_replace('/^\s*\|.*\|\s*$/m', '', $body);
                $body = (string) preg_replace('/^\s*[-*_]{3,}\s*$/m', '', $body);
                $body = trim((string) preg_replace('/\n{3,}/', "\n\n", $body));
                if (strlen($body) < 40) {
                    continue;
                }
                $body = mb_substr($body, 0, 800);
                $i++;
                $chunks[] = [
                    'chunk_id'      => 'readme-section-'.$i,
                    'source'        => 'README.md',
                    'section'       => $heading,
                    'content'       => $body,
                    'allowed_roles' => $staffAll,
                ];
            }
        }

        return $chunks;
    }

    /**
     * Extract normalized lowercase search tokens for keyword-fallback retrieval.
     *
     * @return array<int, string>
     */
    protected function extractKeywords(string $text): array
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9_\-\/\s]/', ' ', $text));
        $stop = ['the', 'and', 'for', 'are', 'with', 'that', 'this', 'from', 'can', 'not', 'only', 'you', 'your', 'has', 'have', 'been', 'will', 'was', 'were', 'all', 'any', 'into', 'when', 'where', 'what', 'how', 'why', 'via', 'use'];
        $tokens = array_values(array_filter(
            preg_split('/\s+/', $clean) ?: [],
            fn (string $t) => strlen($t) >= 2 && ! in_array($t, $stop, true)
        ));

        return array_values(array_unique(array_slice($tokens, 0, 80)));
    }

    /**
     * Optional OpenAI-compatible embeddings call. Returns null on failure so indexing stays resilient.
     *
     * @return array<int, float>|null
     */
    protected function fetchEmbedding(string $input, string $apiKey, string $model): ?array
    {
        try {
            $res = Http::withToken($apiKey)
                ->timeout(15)
                ->post('https://api.openai.com/v1/embeddings', [
                    'model' => $model,
                    'input' => mb_substr($input, 0, 4000),
                ]);

            if (! $res->successful()) {
                return null;
            }

            $vec = $res->json('data.0.embedding');

            return is_array($vec) ? array_map('floatval', $vec) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
