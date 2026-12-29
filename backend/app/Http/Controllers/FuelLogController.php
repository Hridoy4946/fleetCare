<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFuelLogRequest;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\FuelEfficiencyService;
use App\Services\TripCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * FuelLogController — Feature 7: fuel consumption ledger.
 *
 * Fleet managers see every log, the anomaly banner and per-vehicle efficiency.
 * Company drivers see and create only their own logs, and are not shown
 * anomaly flags.
 *
 * Served by /fleet/fuel-logs (routes/motiur.php). The template's older
 * /fuel-logs routes in routes/web.php point here as well.
 */
class FuelLogController extends Controller
{
    /** Anomalies flagged within this many days count as "active" in the banner. */
    private const ACTIVE_ANOMALY_DAYS = 30;

    public function __construct(private readonly FuelEfficiencyService $fuel)
    {
    }

    /**
     * GET /fleet/fuel-logs
     * Filters: vehicle_id, anomaly=1 (managers only), from, to (Y-m-d).
     */
    public function index(Request $request): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);
        $driver    = $isManager ? null : $this->driverProfileOrAbort($user);

        $filters = $request->validate([
            'vehicle_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'anomaly'    => ['nullable', 'boolean'],
            'from'       => ['nullable', 'date'],
            'to'         => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = FuelLog::query()->visibleTo($user);

        if (! empty($filters['vehicle_id'])) {
            $query->where('vehicle_id', $filters['vehicle_id']);
        }

        $anomalyOnly = $isManager && $request->boolean('anomaly');

        if ($anomalyOnly) {
            $query->where('is_anomaly', true);
        }

        if (! empty($filters['from'])) {
            $query->where('logged_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('logged_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        $logs = $query->orderByDesc('logged_at')->paginate(20)->withQueryString();

        $vehicles = Vehicle::query()->orderBy('plate_number')->get()
            ->keyBy(fn (Vehicle $vehicle) => (string) $vehicle->getKey());

        $monthLogs = FuelLog::query()->visibleTo($user)
            ->where('logged_at', '>=', now()->startOfMonth())
            ->get(['liters', 'cost', 'efficiency_km_per_l']);

        $stats = [
            'month_fills'  => $monthLogs->count(),
            'month_liters' => round((float) $monthLogs->sum('liters'), 1),
            'month_cost'   => round((float) $monthLogs->sum('cost'), 2),
            'month_avg_efficiency' => $monthLogs->whereNotNull('efficiency_km_per_l')->avg('efficiency_km_per_l'),
        ];

        $view = [
            'logs'        => $logs,
            'vehicles'    => $vehicles,
            'filters'     => $filters,
            'anomalyOnly' => $anomalyOnly,
            'isManager'   => $isManager,
            'stats'       => $stats,
            'tolerance'   => $this->fuel->tolerancePercent(),
            'window'      => $this->fuel->window(),
        ];

        if ($isManager) {
            $activeSince = now()->subDays(self::ACTIVE_ANOMALY_DAYS)->startOfDay();

            $view['activeAnomalyCount'] = FuelLog::query()->anomalies()
                ->where('logged_at', '>=', $activeSince)
                ->count();

            $view['recentAnomalies'] = FuelLog::query()->anomalies()
                ->where('logged_at', '>=', $activeSince)
                ->orderByDesc('logged_at')
                ->limit(5)
                ->get();

            $view['activeAnomalyDays'] = self::ACTIVE_ANOMALY_DAYS;
            $view['efficiency']        = $this->fuel->vehicleEfficiencySummary();
            $view['unauditedCount']    = FuelLog::query()->unaudited()->count();
            $view['driverLabels']      = $this->driverLabels(
                $logs->getCollection()->pluck('driver_id')
                    ->merge($view['recentAnomalies']->pluck('driver_id'))
            );
        } else {
            $view['driver']   = $driver;
            $view['lastFill'] = FuelLog::query()->visibleTo($user)->orderByDesc('logged_at')->first();
        }

        return view('fuel.index', $view);
    }

    /**
     * GET /fleet/fuel-logs/create
     */
    public function create(Request $request): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);
        $driver    = $isManager ? null : $this->driverProfileOrAbort($user);

        $vehicles = Vehicle::query()
            ->where('lifecycle_state', '!=', Vehicle::LIFECYCLE_RETIRED)
            ->orderBy('plate_number')
            ->get();

        // In progress first, then recently completed, so a late receipt still reaches its trip's cost.
        $trips = app(TripCostService::class)->allocatableTrips($driver ? (string) $driver->getKey() : null);

        $drivers = $isManager
            ? Driver::query()->where('status', Driver::STATUS_ACTIVE)->orderBy('employee_id')->get()
            : collect();

        return view('fuel.create', [
            'isManager'     => $isManager,
            'vehicles'      => $vehicles,
            'drivers'       => $drivers,
            'driverLabels'  => $this->driverLabels($drivers->map(fn (Driver $d) => (string) $d->getKey())),
            'trips'         => $trips,
            // A driver on a trip gets that trip's vehicle pre-selected.
            'currentTrip'   => $driver ? $trips->firstWhere('status', Trip::STATUS_IN_PROGRESS) : null,
            'lastOdometers' => $this->fuel->lastOdometers(),
        ]);
    }

    /**
     * POST /fleet/fuel-logs
     */
    public function store(StoreFuelLogRequest $request): RedirectResponse
    {
        $log = $this->fuel->recordFuelLog($request->fuelLogData());

        AuditLog::record('fuel_log.created', 'FuelLog', (string) $log->getKey(), null, $log->toArray());

        $redirect = redirect()->route('fleet.fuel-logs.index');

        if ($log->efficiency_km_per_l === null) {
            return $redirect->with('success', 'Fuel log saved. Efficiency will be calculated from the next fill.');
        }

        $summary = sprintf(
            'Fuel log saved: %s km since the last fill at %s km/L.',
            number_format($log->distance_delta, 1),
            number_format($log->efficiency_km_per_l, 2),
        );

        if ($log->is_anomaly && $request->isManager()) {
            return $redirect->with('warning', $summary.' Flagged as an anomaly: '.$log->anomaly_reason);
        }

        return $redirect->with('success', $summary);
    }

    /**
     * GET /fuel-logs/{fuelLog}: legacy route from routes/web.php.
     * Opens the ledger filtered to the log's vehicle.
     */
    public function show(Request $request, FuelLog $fuelLog): RedirectResponse
    {
        $user   = $request->user();
        $driver = FuelLog::driverProfileFor($user);

        abort_unless(
            FuelLog::managesFleet($user) || ($driver && (string) $driver->getKey() === (string) $fuelLog->driver_id),
            403,
        );

        return redirect()->route('fleet.fuel-logs.index', ['vehicle_id' => $fuelLog->vehicle_id]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function driverProfileOrAbort(?User $user): Driver
    {
        abort_unless(FuelLog::isCompanyDriver($user), 403, 'Fuel logs are available to fleet managers and drivers only.');

        $driver = FuelLog::driverProfileFor($user);

        abort_if($driver === null, 403, 'Your account is not linked to a driver profile. Ask a fleet manager to link it.');

        return $driver;
    }

    /**
     * Display names for driver ids: first and last name when present,
     * otherwise the linked user's name, otherwise the employee id.
     *
     * @param  Collection<int, mixed>  $driverIds
     * @return array<string, string>  driver_id => label
     */
    private function driverLabels(Collection $driverIds): array
    {
        $ids = $driverIds->filter()->map(fn ($id) => (string) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $drivers = Driver::query()->whereIn('_id', $ids->all())->get();

        $users = User::query()
            ->whereIn('_id', $drivers->pluck('user_id')->filter()->map(fn ($id) => (string) $id)->unique()->values()->all())
            ->get()
            ->keyBy(fn (User $user) => (string) $user->getKey());

        $labels = [];

        foreach ($drivers as $driver) {
            $name = trim(($driver->first_name ?? '').' '.($driver->last_name ?? ''))
                ?: $users->get((string) $driver->user_id)?->name
                ?: 'Driver';

            $labels[(string) $driver->getKey()] = $driver->employee_id ? "{$name} ({$driver->employee_id})" : $name;
        }

        return $labels;
    }
}
