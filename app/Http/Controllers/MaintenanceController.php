<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SparePart;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\InventoryService;
use App\Services\MaintenanceThresholdService;
use App\Services\VendorScoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Feature 10: Open → Assigned to Vendor → In Progress → Completed → Closed. */
class MaintenanceController extends Controller
{
    use RequiresMaintenanceRole;

    public function __construct(
        private MaintenanceThresholdService $threshold,
        private InventoryService $inventory,
        private VendorScoreService $vendorScores
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeMaintenanceRead();
        $query = WorkOrder::with(['vehicle', 'vendor']);
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        if ($request->filled('scope')) $query->where('scope', $request->input('scope'));
        if ($request->filled('vehicle_id')) $query->where('vehicle_id', $request->input('vehicle_id'));
        return view('maintenance.index', [
            'workOrders' => $query->orderByDesc('created_at')->paginate(15)->withQueryString(),
            'statuses' => WorkOrder::STATUSES,
            'scopes' => WorkOrder::SCOPES,
        ]);
    }

    public function create(): View
    {
        $this->authorizeMaintenanceWrite();
        return $this->form(new WorkOrder);
    }

    public function edit(WorkOrder $maintenance): View
    {
        $this->authorizeMaintenanceWrite();
        $this->assertEditable($maintenance);
        return $this->form($maintenance);
    }

    private function form(WorkOrder $order): View
    {
        return view('maintenance.form', [
            'order' => $order,
            'vehicles' => Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->orderBy('plate_number')->get(),
            'vendors' => Vendor::where('active', true)->orderBy('name')->get(),
            'parts' => SparePart::where('active', true)->orderBy('name')->get(),
            'scopes' => WorkOrder::SCOPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $this->validated($request);
        Vehicle::findOrFail($data['vehicle_id']);
        $this->checkVendor($data['vendor_id'] ?? null);
        $data['status'] = WorkOrder::STATUS_OPEN;
        $data['requested_by'] = (string) auth()->id();
        $data['parts_consumed'] = [];
        $data['status_history'] = [$this->event(WorkOrder::STATUS_OPEN)];
        $order = WorkOrder::create($data);
        AuditLog::record('work_order.created', 'WorkOrder', (string) $order->getKey(), null, $order->toArray());
        return redirect()->route('maintenance.show', $order)->with('success', 'Work order opened.');
    }

    public function update(Request $request, WorkOrder $maintenance): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $this->assertEditable($maintenance);
        $data = $this->validated($request);
        Vehicle::findOrFail($data['vehicle_id']);
        $this->checkVendor($data['vendor_id'] ?? null);
        $before = $maintenance->toArray();
        $maintenance->update($data);
        AuditLog::record('work_order.updated', 'WorkOrder', (string) $maintenance->getKey(), $before, $maintenance->fresh()->toArray());
        return redirect()->route('maintenance.show', $maintenance)->with('success', 'Work order updated.');
    }

    /** Resource route uses {maintenance}; custom action routes also use {maintenance}. */
    public function show(WorkOrder $maintenance): View
    {
        $this->authorizeMaintenanceRead();
        $maintenance->load(['vehicle', 'vendor']);
        return view('maintenance.show', ['order' => $maintenance]);
    }

    /** Assign selected vendor (legacy name: approve). */
    public function approve(Request $request, WorkOrder $maintenance): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        if (! in_array($maintenance->status, [WorkOrder::STATUS_OPEN, WorkOrder::STATUS_PENDING_APPROVAL], true)) {
            return back()->with('error', 'Only Open / Pending Approval orders can be assigned.');
        }
        $data = $request->validate(['vendor_id' => ['required', 'string']]);
        $this->checkVendor($data['vendor_id']);
        $before = $maintenance->toArray();
        $maintenance->update([
            'vendor_id' => $data['vendor_id'], 'status' => WorkOrder::STATUS_ASSIGNED,
            'approved_by' => (string) auth()->id(),
            'status_history' => $this->addEvent($maintenance, WorkOrder::STATUS_ASSIGNED),
        ]);
        AuditLog::record('work_order.assigned', 'WorkOrder', (string) $maintenance->getKey(), $before, $maintenance->toArray());
        return back()->with('success', 'Work order assigned to vendor.');
    }

    public function start(WorkOrder $maintenance): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        if (! in_array($maintenance->status, [WorkOrder::STATUS_ASSIGNED, WorkOrder::STATUS_APPROVED], true)) {
            return back()->with('error', 'Order must be assigned before work begins.');
        }
        if (! $maintenance->vendor_id || ! Vendor::where('_id', $maintenance->vendor_id)->where('active', true)->exists()) {
            return back()->with('error', 'Choose an active vendor first.');
        }
        if (Trip::where('vehicle_id', $maintenance->vehicle_id)->whereIn('status', [Trip::STATUS_SCHEDULED, Trip::STATUS_IN_PROGRESS])->exists()) {
            return back()->with('error', 'Cannot start maintenance while the vehicle has an active or scheduled trip.');
        }
        $before = $maintenance->toArray();
        DB::connection('mongodb')->transaction(function () use ($maintenance): void {
            $maintenance->update(['status' => WorkOrder::STATUS_IN_PROGRESS, 'started_at' => now(),
                'status_history' => $this->addEvent($maintenance, WorkOrder::STATUS_IN_PROGRESS)]);
            Vehicle::where('_id', $maintenance->vehicle_id)->where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
                ->update(['lifecycle_state' => Vehicle::LIFECYCLE_IN_MAINTENANCE]);
            AuditLog::record('work_order.started', 'WorkOrder', (string) $maintenance->getKey(), null, ['status' => WorkOrder::STATUS_IN_PROGRESS]);
        });
        return back()->with('success', 'Work started; vehicle placed In Maintenance.');
    }

    /** Stock decrement, movement posting, WO completion and vehicle cost are atomic. */
    public function complete(Request $request, WorkOrder $maintenance): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate([
            'completed_date' => ['required', 'date', 'before_or_equal:today'],
            'odometer_at_service' => ['required', 'numeric', 'min:0'],
            'invoice_reference' => ['nullable', 'string', 'max:100'],
            'labor_cost' => ['required', 'numeric', 'min:0'],
            'quality_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        DB::connection('mongodb')->transaction(function () use ($maintenance, $data): void {
            $maintenance->refresh();
            if ($maintenance->status !== WorkOrder::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages(['status' => 'Only In Progress orders can be completed.']);
            }
            $before = $maintenance->toArray();
            $consumed = $this->inventory->consumeForWorkOrder($maintenance);
            $partCost = collect($consumed)->sum('line_total');
            $total = $partCost + (float) $data['labor_cost'];
            $maintenance->update($data + [
                'status' => WorkOrder::STATUS_COMPLETED, 'parts_consumed' => $consumed, 'cost' => $total,
                'status_history' => $this->addEvent($maintenance, WorkOrder::STATUS_COMPLETED),
            ]);
            Vehicle::where('_id', $maintenance->vehicle_id)->increment('maintenance_cost_total', $total);
            if ($maintenance->scope === WorkOrder::SCOPE_PREVENTIVE) {
                $this->threshold->advanceServiceThreshold((string) $maintenance->vehicle_id);
            }
            $stillOpen = WorkOrder::where('vehicle_id', $maintenance->vehicle_id)
                ->where('status', WorkOrder::STATUS_IN_PROGRESS)->exists();
            if (! $stillOpen) {
                Vehicle::where('_id', $maintenance->vehicle_id)->where('lifecycle_state', Vehicle::LIFECYCLE_IN_MAINTENANCE)
                    ->update(['lifecycle_state' => Vehicle::LIFECYCLE_ACTIVE]);
            }
            AuditLog::record('work_order.completed', 'WorkOrder', (string) $maintenance->getKey(), $before, $maintenance->fresh()->toArray());
            if ($maintenance->vendor_id && ($vendor = Vendor::find($maintenance->vendor_id))) {
                $this->vendorScores->refresh($vendor);
            }
        });
        return redirect()->route('maintenance.show', $maintenance)->with('success', 'Completed. Inventory, maintenance cost, and vendor score updated.');
    }

    public function close(WorkOrder $maintenance): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        if ($maintenance->status !== WorkOrder::STATUS_COMPLETED) {
            return back()->with('error', 'Only Completed work orders can be closed.');
        }
        if (! $maintenance->no_parts_required
            && ($maintenance->parts_planned ?? [])
            && count($maintenance->parts_planned) !== count($maintenance->parts_consumed ?? [])) {
            return back()->with('error', 'Cannot close: consumed parts do not match planned parts.');
        }
        $before = $maintenance->toArray();
        $maintenance->update(['status' => WorkOrder::STATUS_CLOSED, 'closed_at' => now(),
            'status_history' => $this->addEvent($maintenance, WorkOrder::STATUS_CLOSED)]);
        AuditLog::record('work_order.closed', 'WorkOrder', (string) $maintenance->getKey(), $before, $maintenance->toArray());
        return back()->with('success', 'Work order closed.');
    }

    public function destroy(WorkOrder $maintenance): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        if (! in_array($maintenance->status, [WorkOrder::STATUS_OPEN, WorkOrder::STATUS_PENDING_APPROVAL], true)) {
            return back()->with('error', 'Only unassigned work orders may be cancelled.');
        }
        $before = $maintenance->toArray();
        $maintenance->update(['status' => WorkOrder::STATUS_CANCELLED,
            'status_history' => $this->addEvent($maintenance, WorkOrder::STATUS_CANCELLED)]);
        AuditLog::record('work_order.cancelled', 'WorkOrder', (string) $maintenance->getKey(), $before, $maintenance->toArray());
        return redirect()->route('maintenance.index')->with('success', 'Work order cancelled.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'string'],
            'vendor_id' => ['nullable', 'string'],
            'scope' => ['required', Rule::in(WorkOrder::SCOPES)],
            'description' => ['required', 'string', 'max:1000'],
            'scheduled_date' => ['nullable', 'date'],
            'promised_completion_date' => ['nullable', 'date', 'after_or_equal:scheduled_date'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'labor_cost' => ['nullable', 'numeric', 'min:0'],
            'parts_planned' => ['nullable', 'array', 'max:20'],
            'parts_planned.*.spare_part_id' => ['required', 'string', 'distinct'],
            'parts_planned.*.qty' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $data['no_parts_required'] = $request->boolean('no_parts_required');
        $data['parts_planned'] = array_values(array_filter($data['parts_planned'] ?? [], fn ($p) => ! empty($p['spare_part_id'])));
        if ($data['no_parts_required'] && $data['parts_planned']) {
            throw ValidationException::withMessages(['parts_planned' => 'Select either No parts required or a planned parts list.']);
        }
        foreach ($data['parts_planned'] as $line) {
            if (! SparePart::where('_id', $line['spare_part_id'])->where('active', true)->exists()) {
                throw ValidationException::withMessages(['parts_planned' => 'A selected spare part is not available.']);
            }
        }
        return $data;
    }

    private function checkVendor(?string $vendorId): void
    {
        if ($vendorId && ! Vendor::where('_id', $vendorId)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['vendor_id' => 'Select an active vendor.']);
        }
    }

    private function assertEditable(WorkOrder $order): void
    {
        abort_unless(in_array($order->status, [WorkOrder::STATUS_OPEN, WorkOrder::STATUS_PENDING_APPROVAL, WorkOrder::STATUS_ASSIGNED], true), 403,
            'You can only edit a work order before work begins.');
    }

    private function event(string $status): array
    {
        return ['status' => $status, 'at' => now()->toIso8601String(), 'actor_id' => (string) auth()->id()];
    }

    private function addEvent(WorkOrder $order, string $status): array
    {
        return array_merge($order->status_history ?? [], [$this->event($status)]);
    }
}
