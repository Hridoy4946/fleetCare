<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Vehicle;
use App\Services\DispatchService;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * VehicleController
 *
 * Feature 1: Fleet Vehicle Lifecycle & Registration Management
 * Central registry of vehicles with specifications, license plates,
 * engine/chassis numbers, department assignment, and lifecycle states (Active, In Maintenance, Retired).
 */
class VehicleController extends Controller
{
    /**
     * Feature 11 (Maintenance Alert & Mileage Threshold Engine) is consulted
     * so the registry can highlight overdue vehicles and refresh alerts.
     */
    public function __construct(
        protected MaintenanceThresholdService $maintenanceService
    ) {}

    /**
     * Display a listing of vehicles with search, filters, and KPI summary.
     * GET /vehicles
     */
    public function index(Request $request): View|RedirectResponse
    {
        $query = Vehicle::inRegistry();

        // Search by plate, make, model, or engine
        if ($search = trim($request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('plate_number', 'like', "%{$search}%")
                  ->orWhere('make', 'like', "%{$search}%")
                  ->orWhere('model', 'like', "%{$search}%")
                  ->orWhere('engine_number', 'like', "%{$search}%")
                  ->orWhere('chassis_number', 'like', "%{$search}%");
            });
        }

        // Filter by lifecycle state
        if ($state = $request->input('lifecycle_state')) {
            $query->where('lifecycle_state', $state);
        }

        // Filter by department
        if ($dept = $request->input('department')) {
            $query->where('department', $dept);
        }

        // Filter by vehicle type
        if ($type = $request->input('vehicle_type')) {
            $query->where('vehicle_type', $type);
        }

        // The top bar's quick search opens this page first; send driver names on to the driver list.
        if ($search && $request->boolean('quick')
            && ! (clone $query)->exists() && Driver::inRegistry()->matching($search)->exists()) {
            return redirect()->route('drivers.index', ['search' => $search]);
        }

        $vehicles = $query->orderByDesc('created_at')->paginate(12)->withQueryString();

        // KPI Counts for quick tabs
        $stats = [
            'total'          => Vehicle::inRegistry()->count(),
            'active'         => Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_ACTIVE)->count(),
            'in_maintenance' => Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_IN_MAINTENANCE)->count(),
            'retired'        => Vehicle::inRegistry()->where('lifecycle_state', Vehicle::LIFECYCLE_RETIRED)->count(),
        ];

        $departments  = Vehicle::DEPARTMENTS;
        $vehicleTypes = Vehicle::VEHICLE_TYPES;

        // Feature 11: surface overdue maintenance inline on the registry
        $overdueIds = $this->maintenanceService
            ->getOverdueVehicles()
            ->pluck('_id')
            ->map(fn ($id) => (string) $id)
            ->toArray();

        // Same vehicle rules dispatch enforces, keyed by vehicle id.
        $dispatch = app(DispatchService::class);
        $blockers = $vehicles->getCollection()
            ->mapWithKeys(fn (Vehicle $v) => [(string) $v->getKey() => $dispatch->vehicleBlockers($v)])
            ->all();

        return view('vehicles.index', compact('vehicles', 'stats', 'departments', 'vehicleTypes', 'overdueIds', 'blockers'));
    }

    /**
     * Show the form for creating a new vehicle.
     * GET /vehicles/create
     */
    public function create(): View
    {
        $lifecycleStates = Vehicle::LIFECYCLE_STATES;
        $fuelTypes       = Vehicle::FUEL_TYPES;
        $vehicleTypes    = Vehicle::VEHICLE_TYPES;
        $departments     = Vehicle::DEPARTMENTS;

        return view('vehicles.create', compact('lifecycleStates', 'fuelTypes', 'vehicleTypes', 'departments'));
    }

    /**
     * Store a newly created vehicle in the registry.
     * POST /vehicles
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plate_number'        => 'required|string|max:30|unique:mongodb.vehicles,plate_number',
            'engine_number'       => 'required|string|max:50|unique:mongodb.vehicles,engine_number',
            'chassis_number'      => 'required|string|max:50|unique:mongodb.vehicles,chassis_number',
            'make'                => 'required|string|max:100',
            'model'               => 'required|string|max:100',
            'year'                => 'required|integer|min:1980|max:' . (date('Y') + 1),
            'vehicle_type'        => 'required|in:' . implode(',', Vehicle::VEHICLE_TYPES),
            'department'          => 'required|string|max:150',
            'lifecycle_state'     => 'required|in:' . implode(',', Vehicle::LIFECYCLE_STATES),
            'fuel_type'           => 'required|in:' . implode(',', Vehicle::FUEL_TYPES),
            'odometer_km'         => 'required|numeric|min:0',
            'fuel_capacity_l'     => 'nullable|numeric|min:0',
            'acquisition_date'    => 'nullable|date',
            'insurance_expiry'    => 'nullable|date',
            'registration_expiry' => 'nullable|date',
            'next_service_km'     => 'nullable|numeric|min:0',
            // Feature 11: service schedule by mileage and time
            'last_service_km'       => 'nullable|numeric|min:0',
            'service_interval_km'   => 'nullable|numeric|min:1',
            'service_interval_days' => 'nullable|integer|min:1|max:3650',
            'last_service_at'       => 'nullable|date',
            'next_service_at'       => 'nullable|date',
            'notes'               => 'nullable|string|max:1000',
        ]);

        // Normalize plate number to uppercase
        $validated['plate_number'] = strtoupper(trim($validated['plate_number']));

        // Initial lifecycle history entry
        $validated['lifecycle_history'] = [
            [
                'from_state'      => 'Initial Registration',
                'to_state'        => $validated['lifecycle_state'],
                'reason'          => 'Initial fleet vehicle onboarding',
                'changed_by_name' => auth()->user()?->name ?? 'Fleet Manager',
                'changed_by_id'   => auth()->id(),
                'timestamp'       => now()->toIso8601String(),
            ]
        ];

        $vehicle = Vehicle::create($validated);
        $this->maintenanceService->scanVehicle($vehicle);

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'vehicle.registered',
                entity: 'Vehicle',
                entityId: (string) $vehicle->getKey(),
                before: null,
                after: $vehicle->toArray()
            );
        }

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle [{$vehicle->plate_number}] registered successfully in FleetCare.");
    }

    /**
     * Display comprehensive details for a vehicle.
     * GET /vehicles/{vehicle}
     */
    public function show(Vehicle $vehicle): View
    {
        $recentTrips    = $vehicle->trips()->orderByDesc('scheduled_time')->limit(5)->get();
        $openWorkOrders = $vehicle->workOrders()->whereIn('status', ['Approved', 'Assigned to Vendor', 'In Progress'])->get();

        // Feature 11: mileage and date thresholds, the same rules dispatch uses
        $maintenanceState     = $this->maintenanceService->evaluate($vehicle);
        $maintenanceDue       = $maintenanceState['due'] || $maintenanceState['blocked'];
        $approachingThreshold = $maintenanceState['warning'];
        $maintenanceMessages  = array_slice($maintenanceState['messages'], 0, 1); // most severe reason first

        $dispatchBlockers     = app(DispatchService::class)->vehicleBlockers($vehicle);

        return view('vehicles.show', compact('vehicle', 'recentTrips', 'openWorkOrders', 'maintenanceDue', 'approachingThreshold', 'maintenanceMessages', 'dispatchBlockers'));
    }

    /**
     * Show the edit form.
     * GET /vehicles/{vehicle}/edit
     */
    public function edit(Vehicle $vehicle): View
    {
        $lifecycleStates = Vehicle::LIFECYCLE_STATES;
        $fuelTypes       = Vehicle::FUEL_TYPES;
        $vehicleTypes    = Vehicle::VEHICLE_TYPES;
        $departments     = Vehicle::DEPARTMENTS;

        return view('vehicles.edit', compact('vehicle', 'lifecycleStates', 'fuelTypes', 'vehicleTypes', 'departments'));
    }

    /**
     * Update vehicle specifications.
     * PUT/PATCH /vehicles/{vehicle}
     */
    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $validated = $request->validate([
            'plate_number'        => 'required|string|max:30|unique:mongodb.vehicles,plate_number,' . $vehicle->getKey() . ',_id',
            'engine_number'       => 'required|string|max:50|unique:mongodb.vehicles,engine_number,' . $vehicle->getKey() . ',_id',
            'chassis_number'      => 'required|string|max:50|unique:mongodb.vehicles,chassis_number,' . $vehicle->getKey() . ',_id',
            'make'                => 'required|string|max:100',
            'model'               => 'required|string|max:100',
            'year'                => 'required|integer|min:1980|max:' . (date('Y') + 1),
            'vehicle_type'        => 'required|in:' . implode(',', Vehicle::VEHICLE_TYPES),
            'department'          => 'required|string|max:150',
            'fuel_type'           => 'required|in:' . implode(',', Vehicle::FUEL_TYPES),
            'odometer_km'         => 'required|numeric|min:0',
            'fuel_capacity_l'     => 'nullable|numeric|min:0',
            'acquisition_date'    => 'nullable|date',
            'insurance_expiry'    => 'nullable|date',
            'registration_expiry' => 'nullable|date',
            'next_service_km'     => 'nullable|numeric|min:0',
            // Feature 11: service schedule by mileage and time
            'last_service_km'       => 'nullable|numeric|min:0',
            'service_interval_km'   => 'nullable|numeric|min:1',
            'service_interval_days' => 'nullable|integer|min:1|max:3650',
            'last_service_at'       => 'nullable|date',
            'next_service_at'       => 'nullable|date',
            'notes'               => 'nullable|string|max:1000',
        ]);

        $validated['plate_number'] = strtoupper(trim($validated['plate_number']));
        $before = $vehicle->toArray();

        $vehicle->update($validated);
        $this->maintenanceService->scanVehicle($vehicle->fresh());

        if (class_exists(AuditLog::class)) {
            AuditLog::record(
                action: 'vehicle.updated',
                entity: 'Vehicle',
                entityId: (string) $vehicle->getKey(),
                before: $before,
                after: $vehicle->fresh()->toArray()
            );
        }

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle [{$vehicle->plate_number}] specifications updated.");
    }

    /**
     * Feature 1 Lifecycle State Transition:
     * Transition vehicle between Active, In Maintenance, and Retired with reason requirement.
     * PATCH /vehicles/{vehicle}/state
     */
    public function transitionState(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $validated = $request->validate([
            'lifecycle_state' => 'required|in:' . implode(',', Vehicle::LIFECYCLE_STATES),
            'reason'          => 'required|string|min:4|max:500',
        ]);

        $vehicle->transitionTo(
            newState: $validated['lifecycle_state'],
            reason:   $validated['reason'],
            actor:    auth()->user()
        );

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle lifecycle status transitioned to [{$validated['lifecycle_state']}].");
    }

    /**
     * Soft-delete / retire the vehicle.
     * DELETE /vehicles/{vehicle}
     */
    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->transitionTo(
            newState: Vehicle::LIFECYCLE_RETIRED,
            reason:   'Decommissioned / Deleted from active fleet',
            actor:    auth()->user()
        );

        $vehicle->delete();

        return redirect()->route('vehicles.index')
            ->with('success', "Vehicle [{$vehicle->plate_number}] has been retired from the fleet.");
    }
}
