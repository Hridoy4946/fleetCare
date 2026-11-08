<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceAlert;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaintenanceAlertController extends Controller
{
    use RequiresMaintenanceRole;

    public function __construct(private MaintenanceThresholdService $threshold) {}

    public function index(Request $request): View
    {
        $this->authorizeMaintenanceRead();
        $query = MaintenanceAlert::with('vehicle');
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        if ($request->filled('severity')) $query->where('severity', $request->input('severity'));
        return view('alerts.index', ['alerts' => $query->orderByDesc('triggered_at')->paginate(20)->withQueryString()]);
    }

    public function scan(): RedirectResponse
    {
        $this->authorizeMaintenanceWrite();
        $scan = $this->threshold->scanFleet();
        return back()->with('success', "Scanned {$scan['vehicles_scanned']} vehicles; {$scan['alerts_active']} current threshold warnings.");
    }
}
