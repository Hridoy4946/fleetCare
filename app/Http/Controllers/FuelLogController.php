<?php

namespace App\Http\Controllers;

use App\Models\FuelLog;
use App\Models\Vehicle;
use App\Models\Driver;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * FuelLogController
 *
 * Manages fuel refilling records for the fleet.
 */
class FuelLogController extends Controller
{
    /**
     * GET /fuel-logs
     */
    public function index(Request $request): View
    {
        $query = FuelLog::query();

        if ($vehicleId = $request->input('vehicle_id')) {
            $query->where('vehicle_id', $vehicleId);
        }

        if ($from = $request->input('from')) {
            $query->where('filled_at', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->where('filled_at', '<=', $to . ' 23:59:59');
        }

        $fuelLogs = $query->orderByDesc('filled_at')->paginate(20)->withQueryString();
        $vehicles = Vehicle::orderBy('plate_number')->get(['_id', 'plate_number']);

        return view('fuel_logs.index', compact('fuelLogs', 'vehicles'));
    }

    /**
     * GET /fuel-logs/create
     */
    public function create(): View
    {
        $vehicles = Vehicle::active()->orderBy('plate_number')->get();
        $drivers  = Driver::active()->get();

        return view('fuel_logs.create', compact('vehicles', 'drivers'));
    }

    /**
     * POST /fuel-logs
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_id'        => 'required|string',
            'driver_id'         => 'nullable|string',
            'litres_filled'     => 'required|numeric|min:0.01',
            'cost_per_litre'    => 'required|numeric|min:0',
            'odometer_km'       => 'required|numeric|min:0',
            'fuel_station'      => 'nullable|string|max:200',
            'payment_method'    => 'required|in:Cash,Card,Fleet Card',
            'receipt_reference' => 'nullable|string|max:100',
            'filled_at'         => 'required|date',
            'notes'             => 'nullable|string|max:500',
        ]);

        $validated['total_cost'] = $validated['litres_filled'] * $validated['cost_per_litre'];

        $fuelLog = FuelLog::create($validated);

        // Update vehicle odometer if the new reading is higher
        Vehicle::where('_id', $validated['vehicle_id'])
            ->where('odometer_km', '<', $validated['odometer_km'])
            ->update(['odometer_km' => $validated['odometer_km']]);

        AuditLog::record('fuel_log.created', 'FuelLog', (string) $fuelLog->getKey(), null, $fuelLog->toArray());

        return redirect()->route('fuel-logs.index')
            ->with('success', 'Fuel log recorded successfully.');
    }

    /**
     * GET /fuel-logs/{fuelLog}
     */
    public function show(FuelLog $fuelLog): View
    {
        return view('fuel_logs.show', compact('fuelLog'));
    }
}

