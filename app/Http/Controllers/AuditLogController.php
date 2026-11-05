<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * AuditLogController
 *
 * Read-only controller: audit logs are never created or mutated via HTTP.
 * Access restricted to roles: super_admin, fleet_manager.
 */
class AuditLogController extends Controller
{
    /**
     * GET /audit-logs
     */
    public function index(Request $request): View
    {
        $query = AuditLog::query();

        if ($entity = $request->input('entity')) {
            $query->where('entity', $entity);
        }

        if ($action = $request->input('action')) {
            $query->where('action', 'like', $action . '%');
        }

        if ($actorId = $request->input('actor_id')) {
            $query->where('actor_id', $actorId);
        }

        if ($from = $request->input('from')) {
            $query->where('timestamp', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->where('timestamp', '<=', $to . ' 23:59:59');
        }

        $logs = $query->orderByDesc('timestamp')->paginate(30)->withQueryString();

        $entities = ['Vehicle', 'Driver', 'Trip', 'WorkOrder', 'FuelLog', 'User'];

        return view('audit_logs.index', compact('logs', 'entities'));
    }

    /**
     * GET /audit-logs/{auditLog}
     */
    public function show(AuditLog $auditLog): View
    {
        return view('audit_logs.show', compact('auditLog'));
    }
}

