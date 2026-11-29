<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientBooking;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use App\Services\ClientBookingService;
use App\Services\DispatchService;
use App\Services\DriverScheduleService;
use App\Services\Exceptions\DispatchBlocked;
use App\Services\TelematicsFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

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
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(Trip::STATUSES)],
            'vehicle_id' => ['nullable', 'string'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        $query = Trip::with(['vehicle', 'driver.user']);
        if ($role === User::ROLE_DRIVER) {
            $driverId = auth()->user()->driverProfile?->getKey();
            $query->where('driver_id', $driverId ? (string) $driverId : '__unassigned__');
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }
        if ($vehicleId = $filters['vehicle_id'] ?? null) {
            $query->where('vehicle_id', $vehicleId);
        }
        if ($from = $filters['from'] ?? null) {
            $query->where('scheduled_time', '>=', Carbon::parse($from)->startOfDay());
        }
        if ($to = $filters['to'] ?? null) {
            $query->where('scheduled_time', '<', Carbon::parse($to)->addDay()->startOfDay());
        }

        $trips = $query->orderByDesc('scheduled_time')->paginate(20)->withQueryString();
        $statuses = Trip::STATUSES;

        $isManager = $role === User::ROLE_FLEET_MANAGER;

        return view('trips.index', compact('trips', 'statuses', 'isManager'));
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
        $drivers  = Driver::active()->with('user')->orderBy('last_name')->get();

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
<<<<<<< Updated upstream:app/Http/Controllers/TripController.php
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
            return back()
                ->withInput()
                ->withErrors(['dispatch' => $this->dispatchService->getErrors()]);
=======
        $bookingId = $request->validate(['client_booking_id' => 'nullable|string'])['client_booking_id'] ?? null;
        $booking = $bookingId ? ClientBooking::findOrFail($bookingId) : null;
        if ($booking) {
            $request->merge([
                'purpose' => $booking->purpose,
                'route_details' => [
                    'origin' => $booking->pickup_location,
                    'destination' => $booking->dropoff_location,
                    'distance_km' => $request->input('route_details.distance_km'),
                ],
            ]);
>>>>>>> Stashed changes:backend/app/Http/Controllers/TripController.php
        }

        $validated = $request->validate([
            'vehicle_id' => 'required|string',
            'driver_id' => 'required|string',
            'scheduled_time' => 'required|date|after:now',
            'scheduled_end_time' => 'required|date|after:scheduled_time',
            'purpose' => 'required|string|max:300',
            'route_details' => 'required|array:origin,destination,distance_km',
            'route_details.origin' => 'required|string|max:200',
            'route_details.destination' => 'required|string|max:200',
            'route_details.distance_km' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            if ($booking) {
                $this->bookingService->dispatchApprovedBooking($booking, $validated);

                return redirect()->route('bookings.show', $booking)->with('success', 'Client booking dispatched successfully.');
            }
            $trip = $this->dispatchService->dispatch($validated['vehicle_id'], $validated['driver_id'], $validated);
        } catch (DispatchBlocked $e) {
            app(AuditLogger::class)->logDispatchBlocked(
                vehicleId: $validated['vehicle_id'],
                driverId: $validated['driver_id'],
                errors: $e->reasons,
                actor: auth()->user(),
            );

            return back()->withInput()->withErrors(['dispatch' => $e->reasons]);
        } catch (RuntimeException $e) {
            // Feature 6 reports stale bookings and invalid departure windows as domain errors.
            if (! $booking || $e::class !== RuntimeException::class) {
                throw $e;
            }

            return back()->withInput()->withErrors(['dispatch' => $e->getMessage()]);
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
        $canSimulateGps = auth()->user()->role === User::ROLE_FLEET_MANAGER
            && config('fleetcare.telematics_simulator');

        return view('trips.show', compact('trip', 'canSimulateGps'));
    }

    public function telematics(Trip $trip, TelematicsFeedService $feed): JsonResponse
    {
        $this->authorizeTripView($trip);

        return $this->telematicsResponse($trip, $feed);
    }

    public function simulateTelematics(Request $request, Trip $trip, TelematicsFeedService $feed): JsonResponse
    {
        $this->authorizeManager();
        abort_unless(config('fleetcare.telematics_simulator'), 403);
        abort_unless($trip->status === Trip::STATUS_IN_PROGRESS, 409, 'Start the trip before sending demo readings.');

        $data = $request->validate([
            'step' => 'required|integer|min:0|max:'.TelematicsFeedService::DEMO_MAX_STEP,
        ]);
        $origin = $feed->simulate($trip, (int) $data['step']);

        return $this->telematicsResponse($trip, $feed, $origin);
    }

    private function telematicsResponse(Trip $trip, TelematicsFeedService $feed, ?array $demoOrigin = null): JsonResponse
    {
        $recent = $feed->recentForTrip($trip)->map->toFeedPayload();

        return response()->json([
            'trip_status' => $trip->status,
            'latest' => $recent->first(),
            'recent' => $recent,
            'safety' => $feed->safetyForTrip($trip),
            'demo_origin' => $demoOrigin,
        ])->header('Cache-Control', 'private, no-store');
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

        if ($validated['status'] === Trip::STATUS_CANCELLED) {
            abort_unless(auth()->user()->role === User::ROLE_FLEET_MANAGER, 403, 'Only a Fleet Manager can cancel a trip.');
        }

        if (isset($validated['cost_components'])) {
            $costs = $validated['cost_components'];
            $validated['cost_components']['total'] =
                ($costs['fuel_cost'] ?? 0) + ($costs['toll_cost'] ?? 0) + ($costs['misc_cost'] ?? 0);
        }

        $status = DB::connection('mongodb')->transaction(function () use ($trip, $validated) {
            // Lock in the same order used by dispatch, then recheck the saved status.
            Vehicle::whereKey($trip->vehicle_id)->increment('dispatch_revision');
            $schedules = app(DriverScheduleService::class);
            $schedules->lockDriver($trip->driver_id);
            $current = Trip::findOrFail($trip->getKey());
            $next = $validated['status'];

            $allowed = match ($current->status) {
                Trip::STATUS_SCHEDULED => [Trip::STATUS_IN_PROGRESS, Trip::STATUS_CANCELLED],
                Trip::STATUS_IN_PROGRESS => [Trip::STATUS_COMPLETED, Trip::STATUS_CANCELLED],
                default => [],
            };
            if (! in_array($next, $allowed, true)) {
                throw ValidationException::withMessages(['status' => 'Invalid trip status transition.']);
            }

            if ($next === Trip::STATUS_IN_PROGRESS) {
                $driverBusy = Trip::where('driver_id', $current->driver_id)->where('status', Trip::STATUS_IN_PROGRESS)->exists();
                $vehicleBusy = Trip::where('vehicle_id', $current->vehicle_id)->where('status', Trip::STATUS_IN_PROGRESS)->exists();
                if ($driverBusy || $vehicleBusy) {
                    throw ValidationException::withMessages(['status' => 'The assigned driver or vehicle is still on another trip.']);
                }
                $begin = Carbon::parse($validated['actual_start_time'] ?? now());
                $end = $current->scheduled_end_time && $current->scheduled_end_time->gt($begin)
                    ? $current->scheduled_end_time
                    : $begin->copy()->addMinute();
                $issues = $schedules->conflicts($current->driver_id, $begin, $end, true, (string) $current->getKey());
                if ($issues) {
                    throw ValidationException::withMessages(['status' => $issues]);
                }
                $validated['actual_start_time'] = $begin;
            }
            if ($next === Trip::STATUS_COMPLETED) {
                $validated['actual_end_time'] ??= now();
                if ($current->actual_start_time && Carbon::parse($validated['actual_end_time'])->lt($current->actual_start_time)) {
                    throw ValidationException::withMessages(['actual_end_time' => 'Actual arrival must be after departure.']);
                }
                if (isset($validated['end_odometer_km'])) {
                    Vehicle::whereKey($current->vehicle_id)->update(['odometer_km' => $validated['end_odometer_km']]);
                }
            }

            $fields = ['status', 'actual_start_time', 'actual_end_time', 'start_odometer_km', 'end_odometer_km'];
            $before = $current->only($fields);
            $current->update($validated);
            $this->bookingService->recordTripProgress($current);
            AuditLog::record('trip.status_updated', 'Trip', (string) $current->getKey(), $before, $current->only($fields));

            return $current->status;
        }, attempts: 3);

        return back()->with('success', "Trip status updated to [{$status}].");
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
        $validated = $request->validate(['cancellation_reason' => 'required|string|max:500']);

        DB::connection('mongodb')->transaction(function () use ($trip, $validated): void {
            Vehicle::whereKey($trip->vehicle_id)->increment('dispatch_revision');
            app(DriverScheduleService::class)->lockDriver($trip->driver_id);
            $current = Trip::findOrFail($trip->getKey());
            if ($current->status !== Trip::STATUS_SCHEDULED) {
                throw ValidationException::withMessages(['status' => 'Only a scheduled trip can be cancelled here.']);
            }

            $current->update([
                'status' => Trip::STATUS_CANCELLED,
                'cancellation_reason' => $validated['cancellation_reason'],
            ]);
            $this->bookingService->recordTripProgress($current);

            AuditLog::record(
                'trip.cancelled',
                'Trip',
                (string) $current->getKey(),
                ['status' => Trip::STATUS_SCHEDULED],
                ['status' => Trip::STATUS_CANCELLED, 'reason' => $validated['cancellation_reason']],
            );
        }, attempts: 3);

        return redirect()->route('trips.index')->with('success', 'Trip cancelled.');
    }
}

