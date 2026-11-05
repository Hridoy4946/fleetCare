<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Services\DispatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TripController
 *
 * Manages the full trip lifecycle: dispatch (create), status updates,
 * and listing.  Dispatch eligibility is fully delegated to DispatchService.
 */
class TripController extends Controller
{
    public function __construct(
        protected DispatchService $dispatchService
    ) {}

    // -----------------------------------------------------------------------
    // Index
    // -----------------------------------------------------------------------

    /**
     * List all trips with filtering support.
     * GET /trips
     */
    public function index(Request $request): View
    {
        $query = Trip::with(['vehicle', 'driver']); // Note: MongoDB eager loading

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($vehicleId = $request->input('vehicle_id')) {
            $query->where('vehicle_id', $vehicleId);
        }

        if ($from = $request->input('from')) {
            $query->where('scheduled_time', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->where('scheduled_time', '<=', $to . ' 23:59:59');
        }

        $trips    = $query->orderByDesc('scheduled_time')->paginate(20)->withQueryString();
        $statuses = Trip::STATUSES;

        return view('trips.index', compact('trips', 'statuses'));
    }

    // -----------------------------------------------------------------------
    // Dispatch: show form
    // -----------------------------------------------------------------------

    /**
     * Show the trip dispatch form.
     * GET /trips/dispatch
     */
    public function dispatchForm(): View
    {
        $vehicles = Vehicle::active()->orderBy('plate_number')->get();
        $drivers  = Driver::active()->orderBy('created_at')->get();

        return view('trips.dispatch', compact('vehicles', 'drivers'));
    }

    // -----------------------------------------------------------------------
    // Dispatch: store
    // -----------------------------------------------------------------------

    /**
     * Validate eligibility and create a new dispatched trip.
     * POST /trips/dispatch
     */
    public function storeDispatch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id'     => 'required|string',
            'driver_id'      => 'required|string',
            'scheduled_time' => 'required|date|after:now',
            'purpose'        => 'required|string|max:300',
            'route_details'  => 'required|array',
            'route_details.origin'      => 'required|string|max:200',
            'route_details.destination' => 'required|string|max:200',
            'route_details.distance_km' => 'nullable|numeric|min:0',
            'notes'          => 'nullable|string|max:500',
        ]);

        // Delegate all eligibility rules to the domain service
        if (! $this->dispatchService->canDispatch($validated['vehicle_id'], $validated['driver_id'])) {
            return back()
                ->withInput()
                ->withErrors(['dispatch' => $this->dispatchService->getErrors()]);
        }

        try {
            $trip = $this->dispatchService->dispatch(
                vehicleId: $validated['vehicle_id'],
                driverId:  $validated['driver_id'],
                tripData:  $validated
            );
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('trips.show', $trip)
            ->with('success', 'Trip dispatched successfully.');
    }

    // -----------------------------------------------------------------------
    // Show
    // -----------------------------------------------------------------------

    /**
     * Display details of a single trip.
     * GET /trips/{trip}
     */
    public function show(Trip $trip): View
    {
        return view('trips.show', compact('trip'));
    }

    // -----------------------------------------------------------------------
    // Update Status
    // -----------------------------------------------------------------------

    /**
     * Update the status of a trip (e.g., In Progress → Completed).
     * PATCH /trips/{trip}/status
     */
    public function updateStatus(Request $request, Trip $trip): RedirectResponse
    {
        $validated = $request->validate([
            'status'               => 'required|in:' . implode(',', Trip::STATUSES),
            'actual_start_time'    => 'nullable|date',
            'actual_end_time'      => 'nullable|date',
            'start_odometer_km'    => 'nullable|numeric|min:0',
            'end_odometer_km'      => 'nullable|numeric|min:0',
            'cost_components'      => 'nullable|array',
            'cost_components.fuel_cost' => 'nullable|numeric|min:0',
            'cost_components.toll_cost' => 'nullable|numeric|min:0',
            'cost_components.misc_cost' => 'nullable|numeric|min:0',
            'cancellation_reason'  => 'nullable|string|max:500',
        ]);

        $before = $trip->only([
            'status', 'actual_start_time', 'actual_end_time',
            'start_odometer_km', 'end_odometer_km',
        ]);

        // Compute total cost
        if (isset($validated['cost_components'])) {
            $c = $validated['cost_components'];
            $validated['cost_components']['total'] =
                ($c['fuel_cost'] ?? 0) + ($c['toll_cost'] ?? 0) + ($c['misc_cost'] ?? 0);
        }

        // If completing trip — update vehicle odometer
        if ($validated['status'] === Trip::STATUS_COMPLETED && isset($validated['end_odometer_km'])) {
            Vehicle::where('_id', $trip->vehicle_id)
                ->update(['odometer_km' => $validated['end_odometer_km']]);
        }

        $trip->update($validated);

        AuditLog::record(
            action:   'trip.status_updated',
            entity:   'Trip',
            entityId: (string) $trip->getKey(),
            before:   $before,
            after:    $trip->fresh()->only(['status', 'actual_start_time', 'actual_end_time'])
        );

        return back()->with('success', "Trip status updated to [{$trip->status}].");
    }

    // -----------------------------------------------------------------------
    // Cancel
    // -----------------------------------------------------------------------

    /**
     * Cancel a scheduled trip.
     * PATCH /trips/{trip}/cancel
     */
    public function cancel(Request $request, Trip $trip): RedirectResponse
    {
        if ($trip->status === Trip::STATUS_IN_PROGRESS) {
            return back()->with('error', 'Cannot cancel a trip that is already in progress.');
        }

        $validated = $request->validate([
            'cancellation_reason' => 'required|string|max:500',
        ]);

        $before = $trip->only(['status']);
        $trip->update([
            'status'               => Trip::STATUS_CANCELLED,
            'cancellation_reason'  => $validated['cancellation_reason'],
        ]);

        AuditLog::record(
            action:   'trip.cancelled',
            entity:   'Trip',
            entityId: (string) $trip->getKey(),
            before:   $before,
            after:    ['status' => Trip::STATUS_CANCELLED, 'reason' => $validated['cancellation_reason']]
        );

        return redirect()->route('trips.index')->with('success', 'Trip cancelled.');
    }
}

