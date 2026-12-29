<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * AuditLogController
 *
 * Feature 20 — System Audit Trail & Administrative Activity Logging
 *
 * Read-only controller: audit logs are never created, edited, or deleted via HTTP.
 * Access restricted to authorized administrators & fleet managers (super_admin,
 * fleet_manager, admin, manager).
 */
class AuditLogController extends Controller
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * Enforce role-based access control on all audit endpoints.
     */
    private function authorizeAuditAccess(): void
    {
        abort_unless($this->auditLogger->canView(auth()->user()), 403, 'Unauthorized access to system audit trail.');
    }

    /**
     * Build the filtered AuditLog query shared by index() and export().
     */
    private function buildFilteredQuery(Request $request)
    {
        $query = AuditLog::query();

        if ($entity = trim((string) $request->input('entity', ''))) {
            $query->where('entity', $entity);
        }

        if ($entityId = trim((string) $request->input('entity_id', ''))) {
            $query->where('entity_id', 'like', '%' . $entityId . '%');
        }

        if ($action = trim((string) $request->input('action', ''))) {
            $query->where('action', 'like', '%' . $action . '%');
        }

        if ($actorId = trim((string) $request->input('actor_id', ''))) {
            $query->where('actor_id', $actorId);
        }

        if ($actor = trim((string) $request->input('actor', ''))) {
            $query->where(function ($q) use ($actor) {
                $q->where('actor_name', 'like', '%' . $actor . '%')
                  ->orWhere('actor_role', 'like', '%' . $actor . '%')
                  ->orWhere('actor_id', $actor);
            });
        }

        if ($keyword = trim((string) $request->input('q', ''))) {
            $query->where(function ($q) use ($keyword) {
                $q->where('action', 'like', '%' . $keyword . '%')
                  ->orWhere('entity', 'like', '%' . $keyword . '%')
                  ->orWhere('entity_id', 'like', '%' . $keyword . '%')
                  ->orWhere('actor_name', 'like', '%' . $keyword . '%')
                  ->orWhere('summary', 'like', '%' . $keyword . '%');
            });
        }

        if ($from = trim((string) $request->input('from', ''))) {
            try {
                $query->where('timestamp', '>=', Carbon::parse($from)->startOfDay());
            } catch (\Throwable) {
                // Ignore invalid date input
            }
        }

        if ($to = trim((string) $request->input('to', ''))) {
            try {
                $query->where('timestamp', '<=', Carbon::parse($to)->endOfDay());
            } catch (\Throwable) {
                // Ignore invalid date input
            }
        }

        return $query->orderByDesc('timestamp');
    }

    /**
     * GET /audit-logs
     */
    public function index(Request $request): View
    {
        $this->authorizeAuditAccess();

        $logs = $this->buildFilteredQuery($request)->paginate(30)->withQueryString();

        $entities = [
            'Vehicle',
            'Driver',
            'DriverDocument',
            'Trip',
            'ClientBooking',
            'WorkOrder',
            'FuelLog',
            'TollExpense',
            'InsurancePolicy',
            'SparePart',
            'Tire',
            'Vendor',
            'User',
        ];

        return view('audit_logs.index', compact('logs', 'entities'));
    }

    /**
     * GET /audit-logs/{auditLog}
     */
    public function show(AuditLog $auditLog): View
    {
        $this->authorizeAuditAccess();

        $diffRows = $this->auditLogger->computeDiff(
            $auditLog->before_after_payload['before'] ?? null,
            $auditLog->before_after_payload['after'] ?? null
        );

        return view('audit_logs.show', compact('auditLog', 'diffRows'));
    }

    /**
     * GET /audit-logs/export?format=csv|json
     */
    public function export(Request $request): Response
    {
        $this->authorizeAuditAccess();

        $format = strtolower((string) $request->input('format', 'csv'));
        if (! in_array($format, ['csv', 'json'], true)) {
            $format = 'csv';
        }

        $logs = $this->buildFilteredQuery($request)->limit(5000)->get();
        $stamp = now()->format('Ymd_His');

        if ($format === 'json') {
            $payload = $logs->map(fn (AuditLog $log) => [
                'id'         => (string) $log->getKey(),
                'timestamp'  => optional($log->timestamp)->toIso8601String(),
                'actor_id'   => $log->actor_id,
                'actor_name' => $log->actor_name,
                'actor_role' => $log->actor_role,
                'action'     => $log->action,
                'entity'     => $log->entity,
                'entity_id'  => $log->entity_id,
                'summary'    => $log->summary,
                'before'     => $log->before_after_payload['before'] ?? null,
                'after'      => $log->before_after_payload['after'] ?? null,
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
            ])->values()->toArray();

            return response(
                json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                200,
                [
                    'Content-Type'        => 'application/json; charset=UTF-8',
                    'Content-Disposition' => "attachment; filename=\"fleetcare_audit_logs_{$stamp}.json\"",
                    'Cache-Control'       => 'no-cache, no-store',
                ]
            );
        }

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [
            'ID',
            'Timestamp',
            'Actor ID',
            'Actor Name',
            'Actor Role',
            'Action',
            'Entity',
            'Entity ID',
            'Summary',
            'IP Address',
            'Before JSON',
            'After JSON',
        ], ',', '"', '\\');

        foreach ($logs as $log) {
            fputcsv($handle, [
                (string) $log->getKey(),
                optional($log->timestamp)->toIso8601String() ?? '',
                $log->actor_id ?? '',
                $log->actor_name ?? '',
                $log->actor_role ?? '',
                $log->action ?? '',
                $log->entity ?? '',
                $log->entity_id ?? '',
                $log->summary ?? '',
                $log->ip_address ?? '',
                json_encode($log->before_after_payload['before'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($log->before_after_payload['after'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ], ',', '"', '\\');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"fleetcare_audit_logs_{$stamp}.csv\"",
            'Cache-Control'       => 'no-cache, no-store',
        ]);
    }
}
