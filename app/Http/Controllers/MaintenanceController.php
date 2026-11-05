<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * MaintenanceController
 *
 * Manages Work Orders (maintenance requests) through their full lifecycle:
 * creation → approval → in-progress → completion.
 */
class MaintenanceController extends Controller
{
    public function __construct(
        protected MaintenanceThresholdService $thresholdService
    ) {}

    /**
     * GET /maintenance
     */
    public function index(Request $request): View
    {
        $query = WorkOrder::query();

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($scope = $request->input('scope')) {
            $query->where('scope', $scope);
        }
        if ($vehicleId = $request->input('vehicle_id')) {
            $query->where('vehicle_id', $vehicleId);
        }

        $workOrders = $query->orderByDesc('created_at')->paginate(15)->withQueryString();
        $statuses   = WorkOrder::STATUSES;
        $scopes     = WorkOrder::SCOPES;

        return view('maintenance.index', compact('workOrders', 'statuses', 'scopes'));
    }

    /**
     * GET /maintenance/create
     */
    public function create(): View
    {
        $vehicles = Vehicle::orderBy('plate_number')->get();
        $scopes   = WorkOrder::SCOPES;

        return view('maintenance.create', compact('vehicles', 'scopes'));
    }

    /**
     * POST /maintenance
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id'  => 'required|string',
            'scope'       => 'required|in:' . implode(',', WorkOrder::SCOPES),
            'description' => 'required|string|max:1000',
            'labor_cost'  => 'nullable|numeric|min:0',
            'scheduled_date' => 'nullable|date',
            'notes'       => 'nullable|string|max:500',
        ]);

        $validated['status']       = WorkOrder::STATUS_PENDING_APPROVAL;
        $validated['requested_by'] = auth()->id();

        $workOrder = WorkOrder::create($validated);

        // If vehicle is now over threshold, flag it immediately
        if ($this->thresholdService->checkMileageThreshold($validated['vehicle_id'])) {
            Vehicle::where('_id', $validated['vehicle_id'])
                ->update(['lifecycle_state' => Vehicle::LIFECYCLE_IN_MAINTENANCE]);
        }

        AuditLog::record('work_order.created', 'WorkOrder', (string) $workOrder->getKey(), null, $workOrder->toArray());

        return redirect()->route('maintenance.show', $workOrder)
            ->with('success', 'Work order submitted for approval.');
    }

    /**
     * GET /maintenance/{workOrder}
     */
    public function show(WorkOrder $workOrder): View
    {
        return view('maintenance.show', compact('workOrder'));
    }

    /**
     * GET /maintenance/{workOrder}/edit
     */
    public function edit(WorkOrder $workOrder): View
    {
        $scopes = WorkOrder::SCOPES;
        return view('maintenance.edit', compact('workOrder', 'scopes'));
    }

    /**
     * PUT /maintenance/{workOrder}
     */
    public function update(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $validated = $request->validate([
            'scope'          => 'required|in:' . implode(',', WorkOrder::SCOPES),
            'description'    => 'required|string|max:1000',
            'parts_consumed' => 'nullable|array',
            'parts_consumed.*.part_name'  => 'required|string',
            'parts_consumed.*.qty'        => 'required|numeric|min:1',
            'parts_consumed.*.unit_cost'  => 'required|numeric|min:0',
            'labor_cost'     => 'nullable|numeric|min:0',
            'scheduled_date' => 'nullable|date',
            'invoice_reference' => 'nullable|string|max:100',
        ]);

        $before = $workOrder->toArray();
        $workOrder->update($validated);
        $workOrder->recalculateCost();

        AuditLog::record('work_order.updated', 'WorkOrder', (string) $workOrder->getKey(), $before, $workOrder->fresh()->toArray());

        return redirect()->route('maintenance.show', $workOrder)->with('success', 'Work order updated.');
    }

    /**
     * PATCH /maintenance/{workOrder}/approve
     */
    public function approve(WorkOrder $workOrder): RedirectResponse
    {
        $this->authorize('approve', $workOrder); // Policy gate

        $before = ['status' => $workOrder->status];
        $workOrder->update([
            'status'      => WorkOrder::STATUS_APPROVED,
            'approved_by' => auth()->id(),
        ]);

        AuditLog::record('work_order.approved', 'WorkOrder', (string) $workOrder->getKey(), $before, ['status' => WorkOrder::STATUS_APPROVED]);

        return back()->with('success', 'Work order approved.');
    }

    /**
     * PATCH /maintenance/{workOrder}/complete
     */
    public function complete(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $validated = $request->validate([
            'completed_date'     => 'required|date',
            'odometer_at_service'=> 'required|numeric|min:0',
            'invoice_reference'  => 'nullable|string|max:100',
        ]);

        $before = $workOrder->toArray();
        $workOrder->update(array_merge($validated, ['status' => WorkOrder::STATUS_COMPLETED]));
        $workOrder->recalculateCost();

        // Advance the vehicle's service threshold
        if ($workOrder->scope === WorkOrder::SCOPE_PREVENTIVE) {
            $this->thresholdService->advanceServiceThreshold($workOrder->vehicle_id);
        }

        // Restore vehicle to Active lifecycle if no other open work orders remain
        $openCount = WorkOrder::where('vehicle_id', $workOrder->vehicle_id)
            ->whereIn('status', [WorkOrder::STATUS_APPROVED, WorkOrder::STATUS_IN_PROGRESS])
            ->count();

        if ($openCount === 0) {
            Vehicle::where('_id', $workOrder->vehicle_id)
                ->update(['lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE]);
        }

        AuditLog::record('work_order.completed', 'WorkOrder', (string) $workOrder->getKey(), $before, $workOrder->fresh()->toArray());

        return redirect()->route('maintenance.index')->with('success', 'Work order marked as completed.');
    }
}

