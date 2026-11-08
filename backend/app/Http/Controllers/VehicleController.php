<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Vehicle;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * VehicleController
 *
 * Handles fleet vehicle CRUD and lifecycle transitions.
 * Blade templates are automatically loaded from `frontend/views/vehicles/`.
 */
class VehicleController extends Controller
{
    public function __construct(
        protected ?MaintenanceThresholdService $maintenanceService = null
    ) {}

    /**
     * Display a listing of vehicles.
     * GET /vehicles -> frontend/views/vehicles/index.blade.php
     */
    public function index(Request $request): View
    {
        $query = Vehicle::query();

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('plate_number', 'like', "%{$search}%")
                  ->orWhere('department', 'like', "%{$search}%")
                  ->orWhere('make', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%");
            });
        }

        if ($state = $request->input('lifecycle_state')) {
            $query->where('lifecycle_state', $state);
        }

        $vehicles = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        return view('vehicles.index', compact('vehicles'));
    }

    /**
     * Show the form for creating a new vehicle.
     * GET /vehicles/create -> frontend/views/vehicles/create.blade.php
     */
    public function create(): View
    {
        $lifecycleStates = Vehicle::LIFECYCLE_STATES;
        $fuelTypes       = Vehicle::FUEL_TYPES;

        return view('vehicles.create', compact('lifecycleStates', 'fuelTypes'));
    }

    /**
     * Store a newly created vehicle in MongoDB.
     * POST /vehicles
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plate_number'        => 'required|string|max:20|unique:mongodb.vehicles,plate_number',
            'engine_number'       => 'required|string|max:50',
            'chassis_number'      => 'required|string|max:50',
            'make'                => 'required|string|max:100',
            'model'               => 'required|string|max:100',
            'year'                => 'required|integer|min:1990|max:' . (date('Y') + 1),
            'department'          => 'required|string|max:150',
            'lifecycle_state'     => 'required|in:' . implode(',', Vehicle::LIFECYCLE_STATES),
            'fuel_type'           => 'required|in:' . implode(',', Vehicle::FUEL_TYPES),
            'odometer_km'         => 'required|numeric|min:0',
            'fuel_capacity_l'     => 'nullable|numeric|min:0',
            'insurance_expiry'    => 'nullable|date',
            'registration_expiry' => 'nullable|date',
            'next_service_km'     => 'nullable|numeric|min:0',
            'notes'               => 'nullable|string|max:1000',
        ]);

        $vehicle = Vehicle::create($validated);

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action:   'vehicle.created',
                entity:   'Vehicle',
                entityId: (string) $vehicle->getKey(),
                before:   null,
                after:    $vehicle->toArray()
            );
        }

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle [{$vehicle->plate_number}] registered successfully.");
    }

    /**
     * Display the specified vehicle.
     * GET /vehicles/{vehicle} -> frontend/views/vehicles/show.blade.php
     */
    public function show(Vehicle $vehicle): View
    {
        $recentTrips    = $vehicle->trips()->orderByDesc('scheduled_time')->limit(5)->get();
        $openWorkOrders = $vehicle->workOrders()->whereIn('status', ['Approved', 'In Progress'])->get();

        return view('vehicles.show', compact('vehicle', 'recentTrips', 'openWorkOrders'));
    }

    /**
     * Show the form for editing the specified vehicle.
     * GET /vehicles/{vehicle}/edit -> frontend/views/vehicles/edit.blade.php
     */
    public function edit(Vehicle $vehicle): View
    {
        $lifecycleStates = Vehicle::LIFECYCLE_STATES;
        $fuelTypes       = Vehicle::FUEL_TYPES;

        return view('vehicles.edit', compact('vehicle', 'lifecycleStates', 'fuelTypes'));
    }

    /**
     * Update the specified vehicle in storage.
     * PUT/PATCH /vehicles/{vehicle}
     */
    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $validated = $request->validate([
            'plate_number'        => 'required|string|max:20',
            'engine_number'       => 'required|string|max:50',
            'chassis_number'      => 'required|string|max:50',
            'make'                => 'required|string|max:100',
            'model'               => 'required|string|max:100',
            'year'                => 'required|integer|min:1990|max:' . (date('Y') + 1),
            'department'          => 'required|string|max:150',
            'lifecycle_state'     => 'required|in:' . implode(',', Vehicle::LIFECYCLE_STATES),
            'fuel_type'           => 'required|in:' . implode(',', Vehicle::FUEL_TYPES),
            'odometer_km'         => 'required|numeric|min:0',
            'fuel_capacity_l'     => 'nullable|numeric|min:0',
            'insurance_expiry'    => 'nullable|date',
            'registration_expiry' => 'nullable|date',
            'next_service_km'     => 'nullable|numeric|min:0',
            'notes'               => 'nullable|string|max:1000',
        ]);

        $before = $vehicle->toArray();
        $vehicle->update($validated);

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action:   'vehicle.updated',
                entity:   'Vehicle',
                entityId: (string) $vehicle->getKey(),
                before:   $before,
                after:    $vehicle->fresh()->toArray()
            );
        }

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle [{$vehicle->plate_number}] updated successfully.");
    }

    /**
     * Soft-delete / retire the vehicle.
     * DELETE /vehicles/{vehicle}
     */
    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $before = $vehicle->toArray();
        $vehicle->update(['lifecycle_state' => Vehicle::LIFECYCLE_RETIRED]);
        $vehicle->delete();

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action:   'vehicle.retired',
                entity:   'Vehicle',
                entityId: (string) $vehicle->getKey(),
                before:   $before,
                after:    ['lifecycle_state' => Vehicle::LIFECYCLE_RETIRED, 'deleted_at' => now()]
            );
        }

        return redirect()->route('vehicles.index')
            ->with('success', "Vehicle [{$vehicle->plate_number}] has been retired.");
    }
}

