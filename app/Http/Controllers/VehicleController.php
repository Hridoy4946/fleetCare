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
 * Handles all CRUD operations and lifecycle transitions for fleet vehicles.
 * Business rules beyond simple CRUD are delegated to domain services.
 */
class VehicleController extends Controller
{
    public function __construct(
        protected MaintenanceThresholdService $maintenanceService
    ) {}

    // -----------------------------------------------------------------------
    // Index
    // -----------------------------------------------------------------------

    /**
     * Display a paginated, searchable list of fleet vehicles.
     * GET /vehicles
     */
    public function index(Request $request): View
    {
        $query = Vehicle::query();

        // Search / filter
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('plate_number',  'like', "%{$search}%")
                  ->orWhere('department',  'like', "%{$search}%")
                  ->orWhere('make',        'like', "%{$search}%")
                  ->orWhere('model',       'like', "%{$search}%");
            });
        }

        if ($state = $request->input('lifecycle_state')) {
            $query->where('lifecycle_state', $state);
        }

        if ($dept = $request->input('department')) {
            $query->where('department', $dept);
        }

        $vehicles = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        // Surface maintenance alerts inline on the list page
        $overdueIds = $this->maintenanceService
            ->getOverdueVehicles()
            ->pluck('_id')
            ->map(fn ($id) => (string) $id)
            ->toArray();

        return view('vehicles.index', compact('vehicles', 'overdueIds'));
    }

    // -----------------------------------------------------------------------
    // Create
    // -----------------------------------------------------------------------

    /**
     * Show the form for adding a new vehicle.
     * GET /vehicles/create
     */
    public function create(): View
    {
        $lifecycleStates = Vehicle::LIFECYCLE_STATES;
        $fuelTypes       = Vehicle::FUEL_TYPES;

        return view('vehicles.create', compact('lifecycleStates', 'fuelTypes'));
    }

    // -----------------------------------------------------------------------
    // Store
    // -----------------------------------------------------------------------

    /**
     * Persist a new vehicle record.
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
            'last_service_km'     => 'nullable|numeric|min:0',
            'service_interval_km' => 'nullable|numeric|min:1',
            'service_interval_days' => 'nullable|integer|min:1|max:3650',
            'last_service_date' => 'nullable|date',
            'next_service_date' => 'nullable|date',
            'notes'               => 'nullable|string|max:1000',
        ]);

        $vehicle = Vehicle::create($validated);
        $this->maintenanceService->scanVehicle($vehicle);

        AuditLog::record(
            action:   'vehicle.created',
            entity:   'Vehicle',
            entityId: (string) $vehicle->getKey(),
            before:   null,
            after:    $vehicle->toArray()
        );

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle [{$vehicle->plate_number}] added successfully.");
    }

    // -----------------------------------------------------------------------
    // Show
    // -----------------------------------------------------------------------

    /**
     * Display details for a single vehicle.
     * GET /vehicles/{vehicle}
     */
    public function show(Vehicle $vehicle): View
    {
        $vehicle->load([]);  // eager-load virtual relations if needed

        $recentTrips    = $vehicle->trips()->orderByDesc('scheduled_time')->limit(5)->get();
        $openWorkOrders = $vehicle->workOrders()->whereIn('status', ['Assigned to Vendor', 'Approved', 'In Progress'])->get();

        $maintenanceDue       = $this->maintenanceService->checkMileageThreshold((string) $vehicle->getKey());
        $approachingThreshold = $this->maintenanceService->isApproachingThreshold((string) $vehicle->getKey());

        return view('vehicles.show', compact(
            'vehicle',
            'recentTrips',
            'openWorkOrders',
            'maintenanceDue',
            'approachingThreshold'
        ));
    }

    // -----------------------------------------------------------------------
    // Edit
    // -----------------------------------------------------------------------

    /**
     * Show the edit form for a vehicle.
     * GET /vehicles/{vehicle}/edit
     */
    public function edit(Vehicle $vehicle): View
    {
        $lifecycleStates = Vehicle::LIFECYCLE_STATES;
        $fuelTypes       = Vehicle::FUEL_TYPES;

        return view('vehicles.edit', compact('vehicle', 'lifecycleStates', 'fuelTypes'));
    }

    // -----------------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------------

    /**
     * Update a vehicle record.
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
            'last_service_km'     => 'nullable|numeric|min:0',
            'service_interval_km' => 'nullable|numeric|min:1',
            'service_interval_days' => 'nullable|integer|min:1|max:3650',
            'last_service_date' => 'nullable|date',
            'next_service_date' => 'nullable|date',
            'notes'               => 'nullable|string|max:1000',
        ]);

        $before = $vehicle->toArray();
        $vehicle->update($validated);
        $this->maintenanceService->scanVehicle($vehicle->fresh());

        AuditLog::record(
            action:   'vehicle.updated',
            entity:   'Vehicle',
            entityId: (string) $vehicle->getKey(),
            before:   $before,
            after:    $vehicle->fresh()->toArray()
        );

        return redirect()->route('vehicles.show', $vehicle)
            ->with('success', "Vehicle [{$vehicle->plate_number}] updated successfully.");
    }

    // -----------------------------------------------------------------------
    // Destroy
    // -----------------------------------------------------------------------

    /**
     * Soft-delete a vehicle (retires it from active fleet).
     * DELETE /vehicles/{vehicle}
     */
    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $before = $vehicle->toArray();

        // Set lifecycle to Retired before soft-deleting for data integrity
        $vehicle->update(['lifecycle_state' => Vehicle::LIFECYCLE_RETIRED]);
        $vehicle->delete();

        AuditLog::record(
            action:   'vehicle.retired',
            entity:   'Vehicle',
            entityId: (string) $vehicle->getKey(),
            before:   $before,
            after:    ['lifecycle_state' => Vehicle::LIFECYCLE_RETIRED, 'deleted_at' => now()]
        );

        return redirect()->route('vehicles.index')
            ->with('success', "Vehicle [{$vehicle->plate_number}] has been retired.");
    }
}

