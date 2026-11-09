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
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'fleet_manager', 'manager', 'admin', 'super_admin',
            ], true),
            403
        );

        $validated = $request->validate([
            'vehicle_id' => [
                'required',
                'string',
                \Illuminate\Validation\Rule::exists(Vehicle::class, '_id'),
            ],
            'scope' => [
                'required',
                \Illuminate\Validation\Rule::in(WorkOrder::SCOPES),
            ],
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

        WorkOrder::create($validated);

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

        return view(
            'maintenance.show',
            compact('workOrder', 'spareParts')
        );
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
    public function approve(
        Request $request,
        WorkOrder $workOrder
    ): RedirectResponse {
        abort_unless(
            $request->user()
            && $request->user()->is_active
            && in_array($request->user()->role, [
                'fleet_manager', 'manager', 'admin', 'super_admin',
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

