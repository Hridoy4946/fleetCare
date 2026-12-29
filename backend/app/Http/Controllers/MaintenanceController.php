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
        $vehicles = Vehicle::whereIn('lifecycle_state', [
            Vehicle::LIFECYCLE_ACTIVE,
            Vehicle::LIFECYCLE_IN_MAINTENANCE,
        ])->orderBy('plate_number')->get();
        $scopes   = WorkOrder::SCOPES;

        return view('maintenance.create', compact('vehicles', 'scopes'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        $validated = $request->validate([
            'vehicle_id' => [
                'required',
                'string',
            \Illuminate\Validation\Rule::exists(Vehicle::class, '_id')
                ->whereIn('lifecycle_state', [
                    Vehicle::LIFECYCLE_ACTIVE,
                    Vehicle::LIFECYCLE_IN_MAINTENANCE,
                ]),
            ],
            'scope' => [
                'required',
                \Illuminate\Validation\Rule::in(WorkOrder::SCOPES),
            ],
            'estimated_cost' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'description' => ['required', 'string', 'max:1000'],
            'labor_cost' => [
                'nullable', 'numeric', 'min:0', 'max:100000000',
            ],
        ]);

        $validated['labor_cost'] = round(
            (float) ($validated['labor_cost'] ?? 0),
            2
        );
        $validated['cost'] = $validated['labor_cost'];
        $validated['parts_consumed'] = [];
        $validated['status'] = WorkOrder::STATUS_PENDING_APPROVAL;
        $validated['requested_by'] = (string) $request->user()->getKey();

        app(\App\Services\WorkOrderCreationService::class)->create($validated);

        return redirect()
            ->route('maintenance.index')
            ->with('success', 'Work order submitted.');
    }

    public function show(string $maintenance): View
    {
        $workOrder = WorkOrder::findOrFail($maintenance);

        $spareParts = \App\Models\SparePart::where('is_active', true)
            ->orderBy('name')
            ->get();

        $vendors = \App\Models\Vendor::where('is_active', true)
            ->orderBy('business_name')
            ->get();

        $assignedVendor = $workOrder->vendor_id
            ? \App\Models\Vendor::find($workOrder->vendor_id)
            : null;

        return view('maintenance.show', compact(
            'workOrder',
            'spareParts',
            'vendors',
            'assignedVendor'
        ));
    }

    public function assignVendor(
        Request $request,
        WorkOrder $workOrder
    ): RedirectResponse {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        $data = $request->validate([
            'vendor_id' => ['required', 'string'],
            'scheduled_date' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:today',
            ],
        ]);

        $vendor = \App\Models\Vendor::whereKey($data['vendor_id'])
            ->where('is_active', true)
            ->first();

        if (!$vendor) {
            return back()->withInput()->withErrors([
                'vendor_id' => 'Choose an existing active vendor.',
            ]);
        }

        $updated = WorkOrder::whereKey($workOrder->getKey())
            ->where('status', WorkOrder::STATUS_APPROVED)
            ->update([
                'vendor_id' => (string) $vendor->getKey(),
                'scheduled_date' => new \MongoDB\BSON\UTCDateTime(
                    \Carbon\Carbon::parse($data['scheduled_date'])->startOfDay()
                ),
                'status' => WorkOrder::STATUS_ASSIGNED,
            ]);

        if (!$updated) {
            return back()->withErrors([
                'status' => 'Only an Approved work order can be assigned.',
            ]);
        }

        return redirect()
            ->route('maintenance.show', $workOrder->getKey())
            ->with('success', 'Work order assigned to vendor.');
    }

    public function startRepair(
        Request $request,
        WorkOrder $workOrder
    ): RedirectResponse {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        if (\App\Models\Trip::where('vehicle_id', $workOrder->vehicle_id)
            ->whereIn('status', [\App\Models\Trip::STATUS_SCHEDULED, \App\Models\Trip::STATUS_IN_PROGRESS])->exists()) {
            return back()->withErrors(['status'=>'Cannot start maintenance while the vehicle has an active or scheduled trip.']);
        }

        $vendor = \App\Models\Vendor::whereKey($workOrder->vendor_id)
            ->where('is_active', true)
            ->first();

        if (!$vendor) {
            return back()->withErrors([
                'vendor_id' => 'The assigned vendor must exist and be active.',
            ]);
        }

        $updated = WorkOrder::whereKey($workOrder->getKey())
            ->where('status', WorkOrder::STATUS_ASSIGNED)
            ->where('vendor_id', (string) $vendor->getKey())
            ->update([
                'status' => WorkOrder::STATUS_IN_PROGRESS,
            ]);

        if (!$updated) {
            return back()->withErrors([
                'status' =>
                    'This order has changed or is not Assigned to Vendor. Refresh the page.',
            ]);
        }

        return redirect()
            ->route('maintenance.show', $workOrder->getKey())
            ->with('success', 'Repair started.');
    }

    public function closeOrder(
        Request $request,
        WorkOrder $workOrder,
        \App\Services\WorkOrderClosureService $closure
    ): RedirectResponse {
        abort_unless($request->user(), 403);

        $closure->close(
            $workOrder,
            $request->only('closure_confirmed', 'service_interval_km', 'service_interval_days'),
            $request->user()
        );

        return redirect()
            ->route('maintenance.show', $workOrder->getKey())
            ->with('success', 'Work order closed. Its cost has been posted to the vehicle.');
    }

    public function issuePart(
        Request $request,
        WorkOrder $workOrder,
        \App\Services\WorkOrderInventoryService $inventory
    ): RedirectResponse {
        abort_unless($request->user(), 403);

        $movementRef = $inventory->issue(
            $workOrder,
            $request->only('request_id', 'spare_part_id', 'quantity'),
            $request->user()
        );

        return redirect()
            ->route('maintenance.show', $workOrder->getKey())
            ->with('success', 'Part issued. Movement: ' . $movementRef);
    }
    public function reject(Request $request, WorkOrder $workOrder): RedirectResponse
    {
        $d=$request->validate(['reason'=>'required|string|max:1000']);
        $updated=WorkOrder::whereKey($workOrder->getKey())->where('status',WorkOrder::STATUS_PENDING_APPROVAL)
            ->update(['status'=>WorkOrder::STATUS_REJECTED,'rejection_reason'=>$d['reason'],'rejected_by'=>(string)$request->user()->getKey()]);
        if(!$updated) return back()->withErrors(['status'=>'Only a pending order can be rejected.']);
        AuditLog::record('work_order.rejected','WorkOrder',(string)$workOrder->getKey(),['status'=>WorkOrder::STATUS_PENDING_APPROVAL],['status'=>WorkOrder::STATUS_REJECTED,'reason'=>$d['reason']],$request->user());
        return back()->with('success','Work order rejected.');
    }

    public function approve(
        Request $request,
        WorkOrder $workOrder
    ): RedirectResponse {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        // Only change an order that is still awaiting approval.
        $updated = WorkOrder::whereKey($workOrder->getKey())
            ->where('status', WorkOrder::STATUS_PENDING_APPROVAL)
            ->update([
                'status' => WorkOrder::STATUS_APPROVED,
                'approved_by' => (string) $request->user()->getKey(),
            ]);

        if (!$updated) {
            return redirect()
                ->route('maintenance.show', $workOrder->getKey())
                ->withErrors([
                    'status' => 'This order is no longer pending approval. Check its current status.',
                ]);
        }

        return redirect()
            ->route('maintenance.show', $workOrder->getKey())
            ->with('success', 'Work order approved.');
    }

    public function complete(
        Request $request,
        WorkOrder $workOrder
    ): RedirectResponse {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'super_admin', 'fleet_manager', 'maintenance_staff', 'manager', 'admin',
            ], true),
            403
        );

        $vehicle = Vehicle::findOrFail($workOrder->vehicle_id);

        if ($vehicle->lifecycle_state === Vehicle::LIFECYCLE_RETIRED) {
            return back()->withErrors([
                'vehicle_id' => 'A retired vehicle cannot use this repair-completion workflow.',
            ]);
        }

        $minimumOdometer = max(
            (float) ($vehicle->odometer_km ?? 0),
            (float) ($vehicle->last_service_km ?? 0)
        );

        $data = $request->validate([
            'completed_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:' . $workOrder->created_at->format('Y-m-d'),
                'before_or_equal:today',
            ],
            'odometer_at_service' => [
                'required',
                'numeric',
                'min:' . $minimumOdometer,
                'max:10000000',
            ],
            'invoice_reference' => ['nullable', 'string', 'max:100'],
            'parts_confirmed' => ['required', 'accepted'],
        ]);

        $updated = WorkOrder::whereKey($workOrder->getKey())
            ->where('status', WorkOrder::STATUS_IN_PROGRESS)
            ->update([
                'status' => WorkOrder::STATUS_COMPLETED,
                'completed_date' => new \MongoDB\BSON\UTCDateTime(
                    \Carbon\Carbon::parse($data['completed_date'])->startOfDay()
                ),
                'odometer_at_service' => (float) $data['odometer_at_service'],
                'invoice_reference' => $data['invoice_reference'] ?? null,
                'parts_reviewed_at' => new \MongoDB\BSON\UTCDateTime(),
                'completed_by' => (string) $request->user()->getKey(),
            ]);

        if (!$updated) {
            return back()->withErrors([
                'status' => 'Only an In Progress work order can be completed.',
            ]);
        }

        return redirect()
            ->route('maintenance.show', $workOrder->getKey())
            ->with('success', 'Repair completed.');
    }
}
