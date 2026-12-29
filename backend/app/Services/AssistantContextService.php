<?php

namespace App\Services;

use App\Domain\MaintenancePolicy;
use App\Models\ClientBooking;
use App\Models\Driver;
use App\Models\InsurancePolicy;
use App\Models\KnowledgeChunk;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * AssistantContextService
 *
 * Performs RBAC-first retrieval over `knowledge_chunks` and a small set of
 * strictly role-scoped, read-only live database lookups.
 *
 * Security invariant: role filtering is ALWAYS applied BEFORE ranking/scoring,
 * never after retrieval.
 */
class AssistantContextService
{
    /** Minimum score required in keyword-fallback mode to avoid unrelated noise. */
    protected const MIN_KEYWORD_SCORE = 5.0;

    /**
     * Retrieve top-K RBAC-scoped knowledge chunks and optional read-only live facts.
     *
     * @return array{chunks: array<int, array{chunk_id: string, source: string, section: string, content: string, score: float}>, live_facts: array<int, array{label: string, value: string, source: string}>, retrieval_mode: string}
     */
    public function retrieve(User $user, string $query, int $topK = 5): array
    {
        $role = (string) $user->role;
        $topK = max(1, min($topK, 10));

        $vectorResults = $this->tryVectorSearch($role, $query, $topK);
        if ($vectorResults !== null) {
            return [
                'chunks'         => $vectorResults,
                'live_facts'     => $this->liveLookups($user, $query),
                'retrieval_mode' => 'vector',
            ];
        }

        // Fallback: RBAC filter FIRST, then deterministic keyword scoring in PHP
        $allowedChunks = KnowledgeChunk::where('allowed_roles', $role)->get();
        $queryTokens = $this->tokenize($query);

        $scored = [];
        foreach ($allowedChunks as $chunk) {
            $score = $this->scoreChunk(
                $queryTokens,
                strtolower($query),
                (string) $chunk->section,
                (string) $chunk->content,
                is_array($chunk->keywords) ? $chunk->keywords : []
            );

            $scored[] = [
                'chunk_id' => (string) $chunk->chunk_id,
                'source'   => (string) $chunk->source,
                'section'  => (string) $chunk->section,
                'content'  => (string) $chunk->content,
                'score'    => $score,
            ];
        }

        usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        // Enforce minimum absolute & relative relevance score so tangential chunks are dropped
        $topScore = $scored[0]['score'] ?? 0.0;
        $threshold = max(self::MIN_KEYWORD_SCORE, $topScore * 0.45);
        $matched = array_values(array_filter(
            $scored,
            fn (array $c) => $c['score'] >= $threshold
        ));
        $selected = array_slice($matched, 0, $topK);

        return [
            'chunks'         => $selected,
            'live_facts'     => $this->liveLookups($user, $query),
            'retrieval_mode' => 'keyword',
        ];
    }

    /**
     * Optional Atlas Vector Search with strict pre-filter on `allowed_roles`.
     * Returns null when no API key, index, or Atlas support is available.
     *
     * @return array<int, array{chunk_id: string, source: string, section: string, content: string, score: float}>|null
     */
    protected function tryVectorSearch(string $role, string $query, int $topK): ?array
    {
        $apiKey = trim((string) env('ASSISTANT_OPENAI_API_KEY', ''));
        $index = trim((string) env('ASSISTANT_VECTOR_INDEX', ''));

        if ($apiKey === '' || $index === '') {
            return null;
        }

        try {
            $model = (string) env('ASSISTANT_EMBEDDING_MODEL', 'text-embedding-3-small');
            $res = Http::withToken($apiKey)
                ->timeout(10)
                ->post('https://api.openai.com/v1/embeddings', [
                    'model' => $model,
                    'input' => mb_substr($query, 0, 2000),
                ]);

            if (! $res->successful()) {
                return null;
            }

            $queryVector = $res->json('data.0.embedding');
            if (! is_array($queryVector) || empty($queryVector)) {
                return null;
            }

            $cursor = DB::connection('mongodb')
                ->getCollection('knowledge_chunks')
                ->aggregate([
                    [
                        '$vectorSearch' => [
                            'index'         => $index,
                            'path'          => 'embedding',
                            'queryVector'   => array_map('floatval', $queryVector),
                            'numCandidates' => max($topK * 10, 50),
                            'limit'         => $topK,
                            'filter'        => ['allowed_roles' => ['$eq' => $role]],
                        ],
                    ],
                    [
                        '$project' => [
                            'chunk_id' => 1,
                            'source'   => 1,
                            'section'  => 1,
                            'content'  => 1,
                            'score'    => ['$meta' => 'vectorSearchScore'],
                        ],
                    ],
                ]);

            $results = [];
            foreach ($cursor as $doc) {
                $results[] = [
                    'chunk_id' => (string) ($doc['chunk_id'] ?? ''),
                    'source'   => (string) ($doc['source'] ?? ''),
                    'section'  => (string) ($doc['section'] ?? ''),
                    'content'  => (string) ($doc['content'] ?? ''),
                    'score'    => (float) ($doc['score'] ?? 0.0),
                ];
            }

            return $results;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Strictly role-scoped, read-only live database summaries.
     * Never exposes another user's records or raw MongoDB pipelines.
     *
     * @return array<int, array{label: string, value: string, source: string}>
     */
    protected function liveLookups(User $user, string $query): array
    {
        $role = (string) $user->role;
        $q = strtolower($query);
        $facts = [];
        $wantsStatus = $this->mentionsAny($q, [
            'current status', 'status', 'summary', 'snapshot', 'today',
            'everything', 'overall', 'going on', 'update', 'state',
        ]);

        $asksLicence = $this->mentionsAny($q, ['licen', 'medical']);

        // 1. Client: strictly own bookings count & status summary
        if (in_array($role, [User::ROLE_CLIENT, User::ROLE_INTERNAL_CLIENT], true)) {
            if ($wantsStatus || $this->mentionsAny($q, ['booking', 'bookings', 'request', 'requests', 'pending', 'approved', 'rejected', 'cancel', 'tracking'])) {
                $own = ClientBooking::ownedBy((string) $user->getKey())->get();
                $counts = [];
                foreach ($own as $b) {
                    $st = (string) ($b->status ?? 'Unknown');
                    $counts[$st] = ($counts[$st] ?? 0) + 1;
                }
                $summary = $own->isEmpty()
                    ? 'You currently have 0 transport bookings.'
                    : sprintf(
                        'You have %d booking(s): %s.',
                        $own->count(),
                        implode(', ', array_map(fn ($s, $c) => "{$c} {$s}", array_keys($counts), $counts))
                    );

                $facts[] = [
                    'label'  => 'Your Bookings (Live)',
                    'value'  => $summary,
                    'source' => 'Live: client_bookings',
                ];
            }

            return $facts;
        }

        // 1b. Driver: strictly own assigned trips summary
        if ($role === User::ROLE_DRIVER) {
            if ($asksLicence && ($own = Driver::where('user_id', (string) $user->getKey())->first())) {
                $facts[] = [
                    'label'  => 'Your Licence & Medical (Live)',
                    'value'  => sprintf(
                        'Driving licence expires %s. Medical clearance expires %s.',
                        $this->expiryText($own->license_expiry),
                        $this->expiryText($own->medical_clearance_expiry)
                    ),
                    'source' => 'Live: drivers (scoped to you)',
                ];
            }

            if ($wantsStatus || $this->mentionsAny($q, ['trip', 'trips', 'assigned', 'schedule', 'shift', 'journey'])) {
                try {
                    $driverProfile = Driver::where('user_id', (string) $user->getKey())->first();
                    $trips = $driverProfile
                        ? Trip::where('driver_id', (string) $driverProfile->getKey())->get()
                        : collect();
                    $counts = [];
                    foreach ($trips as $t) {
                        $st = (string) ($t->status ?? 'Unknown');
                        $counts[$st] = ($counts[$st] ?? 0) + 1;
                    }
                    $summary = $trips->isEmpty()
                        ? 'You currently have 0 assigned trips.'
                        : sprintf(
                            'You have %d assigned trip(s): %s.',
                            $trips->count(),
                            implode(', ', array_map(fn ($s, $c) => "{$c} {$s}", array_keys($counts), $counts))
                        );

                    $facts[] = [
                        'label'  => 'Your Trips (Live)',
                        'value'  => $summary,
                        'source' => 'Live: trips (scoped to you)',
                    ];
                } catch (\Throwable $e) {
                    // Fail gracefully
                }
            }

            return $facts;
        }

        // 2. Insurance expiring/expired count (finance, super_admin, fleet_manager, maintenance_staff, manager, admin)
        if (in_array($role, ['finance', 'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin'], true)) {
            // "Expired licences" is a driver question, not an insurance one.
            if ($wantsStatus || $this->mentionsAny($q, ['insurance', 'policy', 'policies', 'fitness', 'tax'])
                || (! $asksLicence && $this->mentionsAny($q, ['expir', 'renew']))) {
                try {
                    $expiringSoon = InsurancePolicy::expiringSoon(30)->count();
                    $expired = InsurancePolicy::expired()->count();
                    $active = InsurancePolicy::active()->count();

                    $facts[] = [
                        'label'  => 'Insurance Policies (Live)',
                        'value'  => sprintf(
                            'Active: %d | Expiring within 30 days: %d | Expired: %d.',
                            $active,
                            $expiringSoon,
                            $expired
                        ),
                        'source' => 'Live: insurance_policies',
                    ];
                } catch (\Throwable $e) {
                    // Fail gracefully
                }
            }
        }

        // 2a. Driver licences and medical clearances (only roles that can open the Drivers pages)
        if ($asksLicence && in_array($role, ['super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin'], true)) {
            $medical = str_contains($q, 'medical');
            $field = $medical ? 'medical_clearance_expiry' : 'license_expiry';
            $expired = [];
            $soon = [];
            foreach (Driver::all() as $driver) {
                $date = $driver->{$field};
                if ($date?->isPast()) {
                    $expired[] = $driver->full_name.' ('.$date->format('d M Y').')';
                } elseif ($date && $date->lte(now()->addDays(30))) {
                    $soon[] = $driver->full_name.' ('.$date->format('d M Y').')';
                }
            }

            $facts[] = [
                'label'  => ($medical ? 'Medical Clearances' : 'Driving Licences').' (Live)',
                'value'  => sprintf(
                    'Expired: %s. Expiring within 30 days: %s.',
                    $expired ? implode(', ', $expired) : 'none',
                    $soon ? implode(', ', $soon) : 'none'
                ),
                'source' => 'Live: drivers',
            ];
        }

        // 2b. Work Orders summary (super_admin, fleet_manager, maintenance_staff, manager, admin)
        if (in_array($role, ['super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin'], true)) {
            if ($wantsStatus || $this->mentionsAny($q, ['work order', 'work orders', 'workorder', 'repair', 'maintenance', 'pending', 'order'])) {
                try {
                    $orders = WorkOrder::all();
                    if ($orders->isEmpty()) {
                        $woSummary = '0 work orders currently recorded.';
                    } else {
                        $counts = [];
                        foreach ($orders as $wo) {
                            $st = (string) ($wo->status ?? 'Unknown');
                            $counts[$st] = ($counts[$st] ?? 0) + 1;
                        }
                        $woSummary = sprintf(
                            '%d total (%s).',
                            $orders->count(),
                            implode(', ', array_map(fn ($s, $c) => "{$c} {$s}", array_keys($counts), $counts))
                        );
                    }

                    $facts[] = [
                        'label'  => 'Work Orders (Live)',
                        'value'  => $woSummary,
                        'source' => 'Live: work_orders',
                    ];
                } catch (\Throwable $e) {
                    // Fail gracefully
                }
            }
        }

        // 3. Overdue maintenance & fleet overview (fleet_manager, super_admin, manager, admin)
        if (in_array($role, ['super_admin', 'fleet_manager', 'manager', 'admin'], true)) {
            if ($wantsStatus || $this->mentionsAny($q, ['maintenance', 'service', 'overdue', 'dispatch', 'block', 'threshold', 'grace', 'odometer'])) {
                try {
                    $nowTs = now()->timestamp;
                    $overdue = [];
                    $blocked = [];
                    foreach (Vehicle::all() as $v) {
                        $eval = MaintenancePolicy::evaluate([
                            'odometer_km'     => $v->odometer_km,
                            'last_service_km' => $v->last_service_km,
                            'next_service_km' => $v->next_service_km,
                        ], $nowTs);
                        if ($eval['blocked']) {
                            $blocked[] = (string) $v->plate_number;
                        } elseif ($eval['due']) {
                            $overdue[] = (string) $v->plate_number;
                        }
                    }

                    $facts[] = [
                        'label'  => 'Maintenance Thresholds (Live)',
                        'value'  => sprintf(
                            'Service due: %d%s | Grace exceeded (blocked): %d%s.',
                            count($overdue),
                            count($overdue) ? ' ('.implode(', ', $overdue).')' : '',
                            count($blocked),
                            count($blocked) ? ' ('.implode(', ', $blocked).')' : ''
                        ),
                        'source' => 'Live: vehicles + MaintenancePolicy',
                    ];
                } catch (\Throwable $e) {
                    // Fail gracefully
                }
            }

            if ($wantsStatus || $this->mentionsAny($q, ['analytics', 'cost', 'cpk', 'overview', 'report', 'dashboard', 'audit', 'fleet', 'vehicle'])) {
                try {
                    $totalVehicles = Vehicle::count();
                    $activeVehicles = Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_ACTIVE)->count();
                    $inMaintenance = Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_IN_MAINTENANCE)->count();
                    $retired = Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_RETIRED)->count();

                    $facts[] = [
                        'label'  => 'Fleet Overview (Live)',
                        'value'  => sprintf(
                            'Vehicles: %d total (%d Active, %d In Maintenance, %d Retired).',
                            $totalVehicles,
                            $activeVehicles,
                            $inMaintenance,
                            $retired
                        ),
                        'source' => 'Live: vehicles',
                    ];
                } catch (\Throwable $e) {
                    // Fail gracefully
                }
            }

            if ($wantsStatus || $this->mentionsAny($q, ['trip', 'trips', 'dispatch', 'journey'])) {
                try {
                    $trips = Trip::all();
                    $counts = [];
                    foreach ($trips as $t) {
                        $st = (string) ($t->status ?? 'Unknown');
                        $counts[$st] = ($counts[$st] ?? 0) + 1;
                    }
                    $tripSummary = $trips->isEmpty()
                        ? '0 trips currently recorded.'
                        : sprintf(
                            '%d total (%s).',
                            $trips->count(),
                            implode(', ', array_map(fn ($s, $c) => "{$c} {$s}", array_keys($counts), $counts))
                        );

                    $facts[] = [
                        'label'  => 'Trips (Live)',
                        'value'  => $tripSummary,
                        'source' => 'Live: trips',
                    ];
                } catch (\Throwable $e) {
                    // Fail gracefully
                }
            }
        }

        return $facts;
    }

    protected function expiryText($date): string
    {
        if (! $date) {
            return 'on a date that is not recorded';
        }

        return $date->format('d M Y').($date->isPast() ? ' (expired)' : '');
    }

    /**
     * @param  array<int, string>  $queryTokens
     * @param  array<int, string>  $chunkKeywords
     */
    protected function scoreChunk(array $queryTokens, string $rawQuery, string $section, string $content, array $chunkKeywords): float
    {
        if (empty($queryTokens)) {
            return 0.0;
        }

        $sectionLower = strtolower($section);
        $contentLower = strtolower($content);
        $score = 0.0;

        foreach ($queryTokens as $token) {
            $tokenHit = false;
            if (in_array($token, $chunkKeywords, true)) {
                $score += 2.0;
                $tokenHit = true;
            }
            if (str_contains($sectionLower, $token)) {
                $score += 4.0;
                $tokenHit = true;
            }
            if (! $tokenHit && str_contains($contentLower, $token)) {
                $score += 1.0;
            }
        }

        // Exact multi-word phrase bonus
        if (strlen($rawQuery) >= 6 && (str_contains($sectionLower, $rawQuery) || str_contains($contentLower, $rawQuery))) {
            $score += 5.0;
        }

        return $score;
    }

    /**
     * @return array<int, string>
     */
    protected function tokenize(string $text): array
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9_\-\/\s]/', ' ', $text));
        $stop = ['the', 'and', 'for', 'are', 'with', 'that', 'this', 'from', 'can', 'not', 'only', 'you', 'your', 'has', 'have', 'been', 'will', 'was', 'were', 'all', 'any', 'into', 'when', 'where', 'what', 'how', 'why', 'via', 'use', 'show', 'tell', 'about', 'does', 'get', 'our', 'please', 'help'];
        $tokens = array_values(array_filter(
            preg_split('/\s+/', $clean) ?: [],
            fn (string $t) => strlen($t) >= 2 && ! in_array($t, $stop, true)
        ));

        return array_values(array_unique($tokens));
    }

    /**
     * @param  array<int, string>  $needles
     */
    protected function mentionsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
