<?php
namespace App\Http\Controllers;
use App\Models\Vehicle;
use App\Models\AuditLog;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\Request;
class MaintenanceAlertController extends Controller
{
    public function index(MaintenanceThresholdService $engine)
    {
        $rows = Vehicle::where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)->orderBy('plate_number')->get()
            ->map(fn ($v) => ['vehicle'=>$v, 'alert'=>$engine->evaluate($v)]);
        return view('maintenance.alerts', compact('rows'));
    }
    public function schedule(Request $request, Vehicle $vehicle)
    {
        abort_if($vehicle->lifecycle_state === Vehicle::LIFECYCLE_RETIRED, 422, 'Retired vehicle');
        $d = $request->validate([
            'last_service_km'=>'required|numeric|min:0|max:'.$vehicle->odometer_km,
            'next_service_km'=>'required|numeric|gt:last_service_km|max:10000000',
            'last_service_at'=>'required|date_format:Y-m-d|before_or_equal:today',
            'next_service_at'=>'required|date_format:Y-m-d|after:last_service_at',
        ]);
        $before = $vehicle->only(array_keys($d));
        foreach ($d as $key=>$value) $vehicle->$key = str_ends_with($key, '_at') ? \Carbon\Carbon::parse($value)->startOfDay() : (float)$value;
        $vehicle->save();
        AuditLog::record('vehicle.schedule_updated', 'Vehicle', (string)$vehicle->getKey(), $before, $vehicle->only(array_keys($d)));
        return back()->with('success', 'Service schedule saved. Alerts are evaluated immediately.');
    }
}
