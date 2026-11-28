<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientBooking;
use App\Models\User;
use App\Services\ClientBookingService;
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
        protected DispatchService $dispatchService,
        protected ClientBookingService $bookingService
    ) {}

    /** Client bookings are viewed through /bookings; raw trip routes are not public. */
    private function authorizeTripView(Trip $trip): void
    {
        $role = auth()->user()?->role;
        if (in_array($role, [User::ROLE_FLEET_MANAGER, User::ROLE_SUPER_ADMIN, User::ROLE_FINANCE], true)) return;
        if ($role === User::ROLE_DRIVER && (string)($trip->driver?->user_id) === (string)auth()->id()) return;
        abort(403);
    }

    private function authorizeManager(): void
    {
        abort_unless(auth()->user()?->role === User::ROLE_FLEET_MANAGER, 403);
    }

    // -----------------------------------------------------------------------
    // Index
    // -----------------------------------------------------------------------

    /**
     * List all trips with filtering support.
     * GET /trips
     */
    public function index(Request $request): View
    {
        $role = auth()->user()?->role;
        abort_unless(in_array($role, [User::ROLE_FLEET_MANAGER, User::ROLE_SUPER_ADMIN, User::ROLE_FINANCE, User::ROLE_DRIVER], true), 403);
        $query = Trip::with(['vehicle', 'driver']);
        if ($role === User::ROLE_DRIVER) {
            $driverId = auth()->user()->driverProfile?->getKey();
            $query->where('driver_id', $driverId ? (string)$driverId : '__unassigned__');
        }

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
    public function dispatchForm(Request $request): View
    {
        $this->authorizeManager();
        $booking = null;
        if ($request->filled('booking_id')) {
            $booking = ClientBooking::findOrFail($request->query('booking_id'));
            abort_unless($booking->status === ClientBooking::STATUS_APPROVED && ! $booking->trip_id, 409, 'Booking is not awaiting assignment.');
        }
        $vehicles = Vehicle::active()->orderBy('plate_number')->get();
        $drivers  = Driver::active()->orderBy('created_at')->get();

        return view('trips.dispatch', compact('vehicles', 'drivers', 'booking'));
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
        $this->authorizeManager();
        $validated = $request->validate([
            'client_booking_id' => 'nullable|string',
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
            app(\App\Services\AuditLogger::class)->logDispatchBlocked(
                vehicleId: $validated['vehicle_id'],
                driverId:  $validated['driver_id'],
                errors:    $this->dispatchService->getErrors(),
                actor:     auth()->user()
            );

            return back()
                ->withInput()
                ->withErrors(['dispatch' => $this->dispatchService->getErrors()]);
        }

        try {
            if (! empty($validated['client_booking_id'])) {
                $booking = ClientBooking::findOrFail($validated['client_booking_id']);
                $trip = $this->bookingService->dispatchApprovedBooking($booking, $validated);
                return redirect()->route('bookings.show', $booking)->with('success', 'Client booking dispatched successfully.');
            }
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
        $this->authorizeTripView($trip);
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
        $this->authorizeTripView($trip);
        abort_unless(in_array(auth()->user()->role, [User::ROLE_DRIVER, User::ROLE_FLEET_MANAGER], true), 403);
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

        if ($trip->client_booking_id) {
            $allowed = [
                Trip::STATUS_SCHEDULED => [Trip::STATUS_IN_PROGRESS, Trip::STATUS_CANCELLED],
                Trip::STATUS_IN_PROGRESS => [Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED],
                Trip::STATUS_COMPLETED => [],
                Trip::STATUS_CANCELLED => [],
            ];
            if (! in_array($validated['status'], $allowed[$trip->status] ?? [], true)) {
                return back()->withErrors(['status' => 'Invalid delivery status transition.']);
            }
        }
        if (auth()->user()->role === User::ROLE_DRIVER && $validated['status'] === Trip::STATUS_CANCELLED) {
            abort(403, 'Only a Fleet Manager can cancel a trip.');
        }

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
        $this->bookingService->recordTripProgress($trip);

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
        $this->authorizeManager();
        if (in_array($trip->status, [Trip::STATUS_IN_PROGRESS, Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED], true)) {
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
        $this->bookingService->recordTripProgress($trip);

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

