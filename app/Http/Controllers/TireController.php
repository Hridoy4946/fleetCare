<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Tire;
use App\Models\Vehicle;
use App\Services\TireService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TireController extends Controller
{
    use RequiresMaintenanceRole;

    public function __construct(private TireService $service) {}

    public function index(Request $request): View
    {
        $this->authorizeMaintenanceRead();
        $q = Tire::with('vehicle');
        if ($request->filled('status')) $q->where('status', $request->input('status'));
        if ($request->boolean('replacement_required')) $q->where('replacement_required', true);
        return view('tires.index', ['tires' => $q->orderByDesc('created_at')->paginate(15)->withQueryString()]);
    }

    public function create(): View
    {
        $this->authorizeMaintenanceWrite();
        return view('tires.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate([
            'serial_number' => ['required', 'string', 'max:80', Rule::unique('mongodb.tires', 'serial_number')],
            'brand' => ['required', 'string', 'max:100'], 'size' => ['required', 'string', 'max:60'],
            'purchase_cost' => ['required', 'numeric', 'min:0'], 'purchase_date' => ['nullable', 'date'],
            'current_tread_mm' => ['nullable', 'numeric', 'min:0', 'max:30'],
            'min_tread_mm' => ['required', 'numeric', 'min:1', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $tire = Tire::create($data + ['status' => Tire::STATUS_IN_STOCK, 'replacement_required' => false, 'rotation_history' => [], 'tread_history' => isset($data['current_tread_mm']) ? [[
            'depth_mm' => (float) $data['current_tread_mm'], 'at' => now()->toIso8601String(), 'notes' => 'At registration',
            'vehicle_id' => null, 'odometer_km' => null,
        ]] : []]);
        if ($tire->needsReplacement()) $tire->update(['replacement_required' => true]);
        AuditLog::record('tire.registered', 'Tire', (string) $tire->getKey(), null, $tire->toArray());
        return redirect()->route('tires.show', $tire)->with('success', 'Tire registered.');
    }

    public function show(Tire $tire): View
    {
        $this->authorizeMaintenanceRead();
        $vehicles = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->orderBy('plate_number')->get();
        return view('tires.show', ['tire' => $tire, 'vehicles' => $vehicles, 'positions' => Tire::POSITIONS]);
    }

    public function install(Request $request, Tire $tire): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate(['vehicle_id' => ['required', 'string'], 'position' => ['required', Rule::in(Tire::POSITIONS)]]);
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        abort_if($vehicle->lifecycle_state === Vehicle::LIFECYCLE_RETIRED, 422, 'Cannot install tires on retired vehicles.');
        $this->service->install($tire, $vehicle, $data['position']);
        return back()->with('success', 'Tire installed and recorded in lifecycle history.');
    }

    public function rotate(Request $request, Tire $tire): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate(['position' => ['required', Rule::in(Tire::POSITIONS)]]);
        $this->service->rotate($tire, $data['position']);
        return back()->with('success', 'Rotation recorded.');
    }

    public function tread(Request $request, Tire $tire): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate(['depth_mm' => ['required', 'numeric', 'min:0', 'max:30'], 'notes' => ['nullable', 'string', 'max:500']]);
        $this->service->recordTread($tire, (float) $data['depth_mm'], $data['notes'] ?? null);
        return back()->with('success', 'Tread reading added.');
    }

    public function retire(Request $request, Tire $tire): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->service->retire($tire, $data['reason']);
        return back()->with('success', 'Tire retired and its cost allocated to the vehicle.');
    }
}
