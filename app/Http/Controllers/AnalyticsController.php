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

/**
 * AnalyticsController
 *
 * Renders dashboard and analytics views.  All heavy computations are delegated
 * to the domain service layer; this controller only orchestrates data for views.
 */
class AnalyticsController extends Controller
{
    public function __construct(
        protected FuelEfficiencyService       $fuelService,
        protected InsuranceExpiryService      $insuranceService,
        protected MaintenanceThresholdService $maintenanceService
    ) {}

    // -----------------------------------------------------------------------
    // Executive Dashboard
    // -----------------------------------------------------------------------

    /**
     * Render the executive fleet summary dashboard.
     * GET /analytics
     */
    public function index(): View
    {
        // Key Performance Indicators (KPIs)
        $kpis = [
            'total_vehicles'       => Vehicle::count(),
            'active_vehicles'      => Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_ACTIVE)->count(),
            'in_maintenance'       => Vehicle::where('lifecycle_state', Vehicle::LIFECYCLE_IN_MAINTENANCE)->count(),
            'total_drivers'        => Driver::where('status', Driver::STATUS_ACTIVE)->count(),
            'trips_this_month'     => Trip::where('scheduled_time', '>=', now()->startOfMonth())->count(),
            'completed_trips'      => Trip::where('status', Trip::STATUS_COMPLETED)->count(),
            'open_work_orders'     => WorkOrder::whereIn('status', [
                WorkOrder::STATUS_OPEN,
                WorkOrder::STATUS_ASSIGNED,
                WorkOrder::STATUS_APPROVED,
                WorkOrder::STATUS_IN_PROGRESS,
            ])->count(),
            'pending_approvals'    => WorkOrder::whereIn('status', [WorkOrder::STATUS_OPEN, WorkOrder::STATUS_PENDING_APPROVAL])->count(),
        ];

        // Alert counts
        $alerts = [
            'insurance_expiring'  => $this->insuranceService->getExpiringInsuranceVehicles(30)->count(),
            'license_expiring'    => $this->insuranceService->getExpiringLicenseDrivers(30)->count(),
            'medical_expiring'    => $this->insuranceService->getExpiringMedicalDrivers(30)->count(),
            'maintenance_overdue' => $this->maintenanceService->getOverdueVehicles()->count(),
        ];

        // Recent trips (last 7 days)
        $recentTrips = Trip::where('scheduled_time', '>=', now()->subDays(7))
            ->orderByDesc('scheduled_time')
            ->limit(10)
            ->get();

        return view('analytics.dashboard', compact('kpis', 'alerts', 'recentTrips'));
    }

    // -----------------------------------------------------------------------
    // Cost Per Kilometer Report
    // -----------------------------------------------------------------------

    /**
     * Render the cost-per-kilometre analytics view.
     * GET /analytics/cost-per-km
     */
    public function costPerKm(Request $request): View
    {
        $from = $request->input('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subMonth()->startOfDay();

        $to = $request->input('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        // Per-vehicle cost-per-km summary
        $summary = $this->fuelService->fleetEfficiencySummary($from, $to);

        // Sort by cost_per_km descending (most expensive vehicles first)
        $summary = $summary->sortByDesc('cost_per_km')->values();

        // Fleet aggregate
        $fleetAggregate = [
            'total_km'        => $summary->sum('total_km'),
            'total_fuel_cost' => $summary->sum('total_fuel_cost'),
            'total_litres'    => $summary->sum('total_litres'),
            'avg_km_per_l'    => $summary->whereNotNull('km_per_litre')->avg('km_per_litre'),
        ];

        if ($fleetAggregate['total_km'] > 0) {
            $fleetAggregate['fleet_cost_per_km'] =
                $fleetAggregate['total_fuel_cost'] / $fleetAggregate['total_km'];
        } else {
            $fleetAggregate['fleet_cost_per_km'] = null;
        }

        return view('analytics.cost_per_km', compact('summary', 'fleetAggregate', 'from', 'to'));
    }

    // -----------------------------------------------------------------------
    // Fuel Efficiency Report
    // -----------------------------------------------------------------------

    /**
     * Render the fuel efficiency report.
     * GET /analytics/fuel-efficiency
     */
    public function fuelEfficiency(Request $request): View
    {
        $from = $request->input('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subMonths(3)->startOfDay();

        $to = $request->input('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        $vehicleEfficiency = $this->fuelService->fleetEfficiencySummary($from, $to)
            ->sortByDesc('km_per_litre')
            ->values();

        return view('analytics.fuel_efficiency', compact('vehicleEfficiency', 'from', 'to'));
    }

    // -----------------------------------------------------------------------
    // Expiry Alerts Report
    // -----------------------------------------------------------------------

    /**
     * Render a consolidated expiry alerts page.
     * GET /analytics/expiry-alerts
     */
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

    // -----------------------------------------------------------------------
    // Department Cost Breakdown
    // -----------------------------------------------------------------------

    /**
     * Render the department-level cost breakdown.
     * GET /analytics/department-costs
     */
    public function departmentCosts(Request $request): View
    {
        $from = $request->input('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subQuarter()->startOfDay();

        $to = $request->input('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        // Aggregate fuel costs per department
        $fuelByDept = FuelLog::where('filled_at', '>=', $from)
            ->where('filled_at', '<=', $to)
            ->get()
            ->groupBy(fn (FuelLog $log) => optional(Vehicle::find($log->vehicle_id))->department ?? 'Unknown')
            ->map(fn ($logs) => round($logs->sum('total_cost'), 2))
            ->sortDesc();

        // Aggregate maintenance costs per department
        $maintenanceByDept = WorkOrder::where('status', WorkOrder::STATUS_COMPLETED)
            ->where('completed_date', '>=', $from)
            ->where('completed_date', '<=', $to)
            ->get()
            ->groupBy(fn (WorkOrder $wo) => optional(Vehicle::find($wo->vehicle_id))->department ?? 'Unknown')
            ->map(fn ($orders) => round($orders->sum('cost'), 2))
            ->sortDesc();

        return view('analytics.department_costs', compact(
            'fuelByDept',
            'maintenanceByDept',
            'from',
            'to'
        ));
    }
}

