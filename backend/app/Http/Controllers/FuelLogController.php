<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FuelLogController extends Controller
{
    public function index(Request $request): View
    {
        $query = FuelLog::query();
        $fuelLogs = $query->orderByDesc('filled_at')->paginate(20)->withQueryString();
        $vehicles = Vehicle::orderBy('plate_number')->get(['_id', 'plate_number']);

        return view('fuel_logs.index', compact('fuelLogs', 'vehicles'));
    }

    public function create(): View
    {
        $vehicles = Vehicle::active()->orderBy('plate_number')->get();
        $drivers  = Driver::active()->get();

        return view('fuel_logs.create', compact('vehicles', 'drivers'));
    }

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
            'filled_at'         => 'required|date',
        ]);

        $validated['total_cost'] = $validated['litres_filled'] * $validated['cost_per_litre'];

        FuelLog::create($validated);

        return redirect()->route('fuel-logs.index')->with('success', 'Fuel log recorded.');
    }

    public function show(FuelLog $fuelLog): View
    {
        return view('fuel_logs.show', compact('fuelLog'));
    }
}

