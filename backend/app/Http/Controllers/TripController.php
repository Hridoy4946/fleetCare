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

class TripController extends Controller
{
    public function __construct(
        protected DispatchService $dispatchService
    ) {}

    public function index(Request $request): View
    {
        $query = Trip::with(['vehicle', 'driver']);

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $trips    = $query->orderByDesc('scheduled_time')->paginate(20)->withQueryString();
        $statuses = Trip::STATUSES;

        return view('trips.index', compact('trips', 'statuses'));
    }

    public function dispatchForm(): View
    {
        $vehicles = Vehicle::active()->orderBy('plate_number')->get();
        $drivers  = Driver::active()->orderBy('created_at')->get();

        return view('trips.dispatch', compact('vehicles', 'drivers'));
    }

    public function storeDispatch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id'                 => 'required|string',
            'driver_id'                  => 'required|string',
            'scheduled_time'             => 'required|date',
            'purpose'                    => 'required|string|max:300',
            'route_details'              => 'required|array',
            'route_details.origin'       => 'required|string|max:200',
            'route_details.destination'  => 'required|string|max:200',
            'route_details.distance_km'  => 'nullable|numeric|min:0',
        ]);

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

        return redirect()->route('trips.show', $trip)->with('success', 'Trip dispatched successfully.');
    }

    public function show(Trip $trip): View
    {
        return view('trips.show', compact('trip'));
    }

    public function updateStatus(Request $request, Trip $trip): RedirectResponse
    {
        $validated = $request->validate([
            'status'            => 'required|in:' . implode(',', Trip::STATUSES),
            'actual_start_time' => 'nullable|date',
            'actual_end_time'   => 'nullable|date',
            'start_odometer_km' => 'nullable|numeric|min:0',
            'end_odometer_km'   => 'nullable|numeric|min:0',
        ]);

        if ($validated['status'] === Trip::STATUS_COMPLETED && isset($validated['end_odometer_km'])) {
            Vehicle::where('_id', $trip->vehicle_id)->update(['odometer_km' => $validated['end_odometer_km']]);
        }

        $trip->update($validated);

        return back()->with('success', "Trip status updated to {$trip->status}.");
    }

    public function cancel(Request $request, Trip $trip): RedirectResponse
    {
        $trip->update(['status' => Trip::STATUS_CANCELLED]);
        return redirect()->route('trips.index')->with('success', 'Trip cancelled.');
    }
}

