<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\FuelEfficiencyService;
use App\Services\InsuranceExpiryService;
use App\Services\MaintenanceThresholdService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function __construct(
        protected FuelEfficiencyService       $fuelService,
        protected InsuranceExpiryService      $insuranceService,
        protected MaintenanceThresholdService $maintenanceService
    ) {}

    public function index(): View
    {
        $kpis = [
            'total_vehicles'    => Vehicle::count(),
            'active_vehicles'   => Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_ACTIVE)->count(),
            'in_maintenance'    => Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_IN_MAINTENANCE)->count(),
            'total_drivers'     => Driver::where('status', Driver::STATUS_ACTIVE)->count(),
            'trips_this_month'  => Trip::where('scheduled_time', '>=', now()->startOfMonth())->count(),
            'completed_trips'   => Trip::where('status', Trip::STATUS_COMPLETED)->count(),
            'open_work_orders'  => WorkOrder::whereIn('status', [WorkOrder::STATUS_APPROVED, WorkOrder::STATUS_IN_PROGRESS])->count(),
            'pending_approvals' => WorkOrder::where('status', WorkOrder::STATUS_PENDING_APPROVAL)->count(),
        ];

        $alerts = [
            'insurance_expiring'  => $this->insuranceService->getExpiringInsuranceVehicles(30)->count(),
            'license_expiring'    => $this->insuranceService->getExpiringLicenseDrivers(30)->count(),
            'medical_expiring'    => $this->insuranceService->getExpiringMedicalDrivers(30)->count(),
            'maintenance_overdue' => $this->maintenanceService->getOverdueVehicles()->count(),
        ];

        $recentTrips = Trip::orderByDesc('scheduled_time')->limit(10)->get();

        return view('analytics.dashboard', compact('kpis', 'alerts', 'recentTrips'));
    }

    public function costPerKm(Request $request): View
    {
        $request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from = $request->input('from') ? Carbon::parse($request->input('from')) : now()->subMonth();
        $to   = $request->input('to') ? Carbon::parse($request->input('to')) : now();

        $summary = $this->fuelService->fleetEfficiencySummary($from, $to)->map(function ($row) use ($from,$to) {
            $id=(string)$row['vehicle']->getKey();
            $row['maintenance_cost']=(float)WorkOrder::where('vehicle_id',$id)->where('status',WorkOrder::STATUS_CLOSED)
                ->whereBetween('cost_posted_at',[$from->copy()->startOfDay(),$to->copy()->endOfDay()])->sum('posted_cost');
            $row['tire_cost']=(float)\App\Models\TireEvent::where('vehicle_id',$id)
                ->whereBetween('created_at',[$from->copy()->startOfDay(),$to->copy()->endOfDay()])->sum('posted_cost');
            $row['total_cost']=$row['total_fuel_cost']+$row['maintenance_cost']+$row['tire_cost'];
            $row['cost_per_km']=$row['total_km']>0 ? $row['total_cost']/$row['total_km'] : null;
            return $row;
        });

        $fleetAggregate = [
            'total_km'          => $summary->sum('total_km'),
            'total_fuel_cost'   => $summary->sum('total_fuel_cost'),
            'total_litres'      => $summary->sum('total_litres'),
            'fleet_cost_per_km' => $summary->sum('total_km') > 0 ? $summary->sum('total_cost') / $summary->sum('total_km') : null,
        ];

        return view('analytics.cost_per_km', compact('summary', 'fleetAggregate', 'from', 'to'));
    }

    public function fuelEfficiency(Request $request): View
    {
        $from = $request->input('from') ? Carbon::parse($request->input('from')) : now()->subMonths(3);
        $to   = $request->input('to') ? Carbon::parse($request->input('to')) : now();

        $vehicleEfficiency = $this->fuelService->fleetEfficiencySummary($from, $to);
        return view('analytics.fuel_efficiency', compact('vehicleEfficiency', 'from', 'to'));
    }

    public function expiryAlerts(): View
    {
        $expiringInsurance = $this->insuranceService->getExpiringInsuranceVehicles(60);
        $expiringLicenses  = $this->insuranceService->getExpiringLicenseDrivers(60);
        $expiringMedical   = $this->insuranceService->getExpiringMedicalDrivers(60);
        $overdueVehicles   = $this->maintenanceService->getOverdueVehicles();

        return view('analytics.expiry_alerts', compact(
            'expiringInsurance',
            'expiringLicenses',
            'expiringMedical',
            'overdueVehicles'
        ));
    }

    public function departmentCosts(Request $request): View
    {
        $from = $request->input('from') ? Carbon::parse($request->input('from')) : now()->subQuarter();
        $to   = $request->input('to') ? Carbon::parse($request->input('to')) : now();

        return view('analytics.department_costs', compact('from', 'to'));
    }
}

