<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    public function __construct(
        protected ?MaintenanceThresholdService $thresholdService = null
    ) {}

    public function index(Request $request): View
    {
        $query = WorkOrder::query();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $workOrders = $query->orderByDesc('created_at')->paginate(15)->withQueryString();
        $statuses   = WorkOrder::STATUSES;
        $scopes     = WorkOrder::SCOPES;

        return view('maintenance.index', compact('workOrders', 'statuses', 'scopes'));
    }

    public function create(): View
    {
        $vehicles = Vehicle::orderBy('plate_number')->get();
        $scopes   = WorkOrder::SCOPES;

        return view('maintenance.create', compact('vehicles', 'scopes'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id'  => 'required|string',
            'scope'       => 'required|in:' . implode(',', WorkOrder::SCOPES),
            'description' => 'required|string|max:1000',
            'labor_cost'  => 'nullable|numeric|min:0',
        ]);

        $validated['status']       = WorkOrder::STATUS_PENDING_APPROVAL;
        $validated['requested_by'] = auth()->id();

        $workOrder = WorkOrder::create($validated);

        return redirect()->route('maintenance.show', $workOrder)->with('success', 'Work order submitted.');
    }

    public function show(WorkOrder $workOrder): View
    {
        return view('maintenance.show', compact('workOrder'));
    }

    public function approve(WorkOrder $workOrder): RedirectResponse
    {
        $workOrder->update([
            'status'      => WorkOrder::STATUS_APPROVED,
            'approved_by' => auth()->id(),
        ]);

        return back()->with('success', 'Work order approved.');
    }

    public function complete(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $validated = $request->validate([
            'completed_date'      => 'required|date',
            'odometer_at_service' => 'required|numeric|min:0',
        ]);

        $workOrder->update(array_merge($validated, ['status' => WorkOrder::STATUS_COMPLETED]));

        return redirect()->route('maintenance.index')->with('success', 'Work order completed.');
    }
}

