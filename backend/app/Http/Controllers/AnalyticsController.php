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
use App\Services\TripCostService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                WorkOrder::STATUS_PENDING_APPROVAL,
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
        $request->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
        $from = $request->input('from') ? Carbon::parse($request->input('from')) : now()->subMonth();
        $to   = $request->input('to') ? Carbon::parse($request->input('to')) : now();

        $summary = $this->fuelService->fleetEfficiencySummary($from, $to)->map(function ($row) use ($from,$to) {
            $id=(string)$row['vehicle']->getKey();
            $row['maintenance_cost']=(float)WorkOrder::where('vehicle_id',$id)->where('status',WorkOrder::STATUS_CLOSED)
                ->whereBetween('cost_posted_at',[$from->copy()->startOfDay(),$to->copy()->endOfDay()])->sum('posted_cost');
            $row['tire_cost']=(float)\App\Models\TireEvent::where('vehicle_id',$id)
                ->whereBetween('created_at',[$from->copy()->startOfDay(),$to->copy()->endOfDay()])->sum('posted_cost');
            $expenses=\App\Models\TollExpense::where('vehicle_id',$id)
                ->whereBetween('logged_at',[$from->copy()->startOfDay(),$to->copy()->endOfDay()])->get();
            $row['road_cost']=(float)$expenses->sum('amount');
            $row['total_cost']=$row['total_fuel_cost']+$row['maintenance_cost']+$row['tire_cost']+$row['road_cost'];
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
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);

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
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);

        $from = $request->input('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subQuarter()->startOfDay();

        $to = $request->input('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        // Aggregate fuel costs per department
        $fuelByDept = FuelLog::where('logged_at', '>=', $from)
            ->where('logged_at', '<=', $to)
            ->get()
            ->groupBy(fn (FuelLog $log) => optional(Vehicle::find($log->vehicle_id))->department ?? 'Unknown')
            ->map(fn ($logs) => round($logs->sum('cost'), 2))
            ->sortDesc();

        // Aggregate maintenance costs per department
        $maintenanceByDept = WorkOrder::where('status', WorkOrder::STATUS_CLOSED)
            ->where('cost_posted_at', '>=', $from)
            ->where('cost_posted_at', '<=', $to)
            ->get()
            ->groupBy(fn (WorkOrder $wo) => optional(Vehicle::find($wo->vehicle_id))->department ?? 'Unknown')
            ->map(fn ($orders) => round($orders->sum('posted_cost'), 2))
            ->sortDesc();

        return view('analytics.department_costs', compact(
            'fuelByDept',
            'maintenanceByDept',
            'from',
            'to'
        ));
    }

    // -----------------------------------------------------------------------
    // Feature 17 — Fleet cost-per-kilometre dashboard (routes/motiur.php)
    // -----------------------------------------------------------------------

    /**
     * GET /fleet/analytics — fleet managers only.
     * Filters: start_date, end_date (Y-m-d), vehicle_id, department.
     */
    public function fleetCost(Request $request, TripCostService $costs): View
    {
        $this->authorizeFleetCost($request);

        [$start, $end, $filters] = $this->fleetCostFilters($request);

        return view('analytics.fleet_cost', [
            'analytics'  => $costs->fleetCostAnalytics($start, $end, $filters['vehicle_id'], $filters['department']),
            'options'    => $costs->cpkFilterOptions(),
            'categories' => TripCostService::CPK_CATEGORIES,
            'filters'    => $filters,
            'start'      => $start,
            'end'        => $end,
        ]);
    }

    /**
     * GET /fleet/analytics/export — the per-vehicle table as CSV, same filters.
     */
    public function exportFleetCost(Request $request, TripCostService $costs): StreamedResponse
    {
        $this->authorizeFleetCost($request);

        [$start, $end, $filters] = $this->fleetCostFilters($request);

        $analytics = $costs->fleetCostAnalytics($start, $end, $filters['vehicle_id'], $filters['department']);
        $filename  = sprintf('fleet-cpk_%s_%s.csv', $start->format('Y-m-d'), $end->format('Y-m-d'));

        return response()->streamDownload(function () use ($analytics) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel keeps non-ASCII names intact

            $categories = array_keys(TripCostService::CPK_CATEGORIES);

            fputcsv($out, ['Vehicle', 'Department', 'Retired', 'Total km', 'Km source', ...array_values(TripCostService::CPK_CATEGORIES), 'Total cost (BDT)', 'CPK (BDT/km)']);

            foreach ($analytics['vehicles'] as $row) {
                fputcsv($out, [
                    $this->csvSafe($row['plate']),
                    $this->csvSafe($row['department']),
                    $row['retired'] ? 'yes' : 'no',
                    number_format($row['total_km'], 1, '.', ''),
                    $row['km_source'],
                    ...array_map(fn (string $key) => number_format($row[$key], 2, '.', ''), $categories),
                    number_format($row['total_cost'], 2, '.', ''),
                    number_format($row['cpk'], 2, '.', ''),
                ]);
            }

            $totals = $analytics['totals'];

            fputcsv($out, [
                'Fleet total', '', '',
                number_format($totals['total_km'], 1, '.', ''),
                '',
                ...array_map(fn (string $key) => number_format($totals[$key], 2, '.', ''), $categories),
                number_format($totals['total_cost'], 2, '.', ''),
                number_format($totals['cpk'], 2, '.', ''),
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function authorizeFleetCost(Request $request): void
    {
        abort_unless(FuelLog::managesFleet($request->user()), 403, 'Fleet analytics are available to fleet managers only.');
    }

    /**
     * Validated filters. Defaults to the last six calendar months up to today.
     *
     * @return array{0: Carbon, 1: Carbon, 2: array{start_date: string, end_date: string, vehicle_id: ?string, department: ?string}}
     */
    private function fleetCostFilters(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'vehicle_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'department' => ['nullable', 'string', 'max:100'],
        ]);

        $end   = isset($validated['end_date']) ? Carbon::createFromFormat('!Y-m-d', $validated['end_date']) : now()->startOfDay();
        $start = isset($validated['start_date']) ? Carbon::createFromFormat('!Y-m-d', $validated['start_date']) : now()->subMonthsNoOverflow(5)->startOfMonth();

        if ($start->gt($end)) {
            [$start, $end] = [$end->copy()->startOfMonth(), $end];
        }

        $months = ($end->year - $start->year) * 12 + $end->month - $start->month + 1;

        if ($months > TripCostService::CPK_MAX_MONTHS) {
            throw ValidationException::withMessages([
                'start_date' => 'Choose a range of at most '.TripCostService::CPK_MAX_MONTHS.' calendar months.',
            ]);
        }

        return [$start, $end->copy()->endOfDay(), [
            'start_date' => $start->format('Y-m-d'),
            'end_date'   => $end->format('Y-m-d'),
            'vehicle_id' => $validated['vehicle_id'] ?? null,
            'department' => isset($validated['department']) ? trim($validated['department']) : null,
        ]];
    }

    /** Stops spreadsheet apps from running a cell that starts with a formula character. */
    private function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
