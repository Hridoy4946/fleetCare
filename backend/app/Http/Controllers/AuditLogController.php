<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = AuditLog::query();

        if ($entity = $request->input('entity')) {
            $query->where('entity', $entity);
        }

        $logs = $query->orderByDesc('timestamp')->paginate(30)->withQueryString();
        $entities = ['Vehicle', 'Driver', 'Trip', 'WorkOrder', 'FuelLog', 'User'];

        return view('audit_logs.index', compact('logs', 'entities'));
    }

    public function show(AuditLog $auditLog): View
    {
        return view('audit_logs.show', compact('auditLog'));
    }
}

