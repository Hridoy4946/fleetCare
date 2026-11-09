<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTollExpenseRequest;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\TollExpense;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\TripCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * TollExpenseController — Feature 8: toll and parking expenses per trip.
 *
 * Fleet managers see every expense, trip cost breakdowns and receipts, and can
 * delete entries. Company drivers log expenses against their own trips and
 * see only what they submitted.
 */
class TollExpenseController extends Controller
{
    /** Trip cost cards shown above the ledger. */
    private const BREAKDOWN_CARDS = 6;

    public function __construct(private readonly TripCostService $costs)
    {
    }

    /**
     * GET /fleet/toll-expenses
     * Filters: trip_id, vehicle_id, type (toll|parking).
     */
    public function index(Request $request): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);

        if (! $isManager) {
            $this->driverProfileOrAbort($user);
        }

        $filters = $request->validate([
            'trip_id'    => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'vehicle_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'type'       => ['nullable', Rule::in(array_keys(TollExpense::TYPES))],
        ]);

        $query = TollExpense::query()->visibleTo($user);

        foreach (['trip_id', 'vehicle_id', 'type'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $totals = [
            'toll'    => (float) (clone $query)->ofType(TollExpense::TYPE_TOLL)->sum('amount'),
            'parking' => (float) (clone $query)->ofType(TollExpense::TYPE_PARKING)->sum('amount'),
            'count'   => (clone $query)->count(),
        ];

        $expenses = $query->orderByDesc('logged_at')->paginate(25)->withQueryString();

        $vehicles = Vehicle::withTrashed()->orderBy('plate_number')->get()
            ->keyBy(fn (Vehicle $vehicle) => (string) $vehicle->getKey());

        $tripIds = $expenses->getCollection()->pluck('trip_id')->map(fn ($id) => (string) $id)->unique()->values();

        $view = [
            'expenses'  => $expenses,
            'vehicles'  => $vehicles,
            'trips'     => Trip::withTrashed()->whereIn('_id', $tripIds->all())->get()
                ->keyBy(fn (Trip $trip) => (string) $trip->getKey()),
            'filters'   => $filters,
            'totals'    => $totals,
            'isManager' => $isManager,
        ];

        if ($isManager) {
            // Cost cards: the filtered trip, or the trips on this page.
            $cardTripIds = ! empty($filters['trip_id'])
                ? [$filters['trip_id']]
                : $tripIds->take(self::BREAKDOWN_CARDS)->all();

            $view['breakdowns']   = $this->costs->breakdowns($cardTripIds);
            $view['tripOptions']  = $this->tripFilterOptions($vehicles);
            $view['driverLabels'] = $this->driverLabels(
                $expenses->getCollection()->pluck('driver_id')
                    ->merge(collect($view['breakdowns'])->map(fn ($row) => $row['trip']->driver_id))
            );
        }

        return view('tolls.index', $view);
    }

    /**
     * GET /fleet/toll-expenses/create
     */
    public function create(Request $request): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);
        $driver    = $isManager ? null : $this->driverProfileOrAbort($user);

        $trips = $this->costs->allocatableTrips($driver ? (string) $driver->getKey() : null);

        return view('tolls.create', [
            'isManager'    => $isManager,
            'trips'        => $trips,
            'vehicles'     => Vehicle::withTrashed()->whereIn('_id', $trips->pluck('vehicle_id')->unique()->values()->all())->get()
                ->keyBy(fn (Vehicle $vehicle) => (string) $vehicle->getKey()),
            'driverLabels' => $isManager ? $this->driverLabels($trips->pluck('driver_id')) : [],
            'recentDays'   => $isManager ? TripCostService::MANAGER_RECENT_DAYS : TripCostService::DRIVER_RECENT_DAYS,
            // Deep link from a trip page: /fleet/toll-expenses/create?trip_id=...
            'selectedTrip' => (string) old('trip_id', $request->query('trip_id', (string) $trips->first()?->getKey())),
        ]);
    }

    /**
     * POST /fleet/toll-expenses
     */
    public function store(StoreTollExpenseRequest $request): RedirectResponse
    {
        $data = $request->expenseData();

        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = $request->file('receipt')->store(TollExpense::RECEIPT_DIR, TollExpense::RECEIPT_DISK);
        }

        try {
            // Saving triggers the trip cost roll-up (TollExpense::booted).
            $expense = TollExpense::create($data);
        } catch (Throwable $e) {
            if (isset($data['receipt_path'])) {
                Storage::disk(TollExpense::RECEIPT_DISK)->delete($data['receipt_path']);
            }

            throw $e;
        }

        AuditLog::record('toll_expense.created', 'TollExpense', (string) $expense->getKey(), null, $expense->toArray());

        $breakdown = $this->costs->breakdowns([$expense->trip_id])[$expense->trip_id] ?? null;

        return redirect()
            ->route('fleet.toll-expenses.index', $request->isManager() ? ['trip_id' => $expense->trip_id] : [])
            ->with('success', sprintf(
                '%s of BDT %s at %s saved.%s',
                $expense->type_label,
                number_format($expense->amount, 2),
                $expense->location_name,
                $breakdown ? ' Trip operating cost is now BDT '.number_format($breakdown['total_trip_cost'], 2).'.' : '',
            ));
    }

    /**
     * DELETE /fleet/toll-expenses/{tollExpense}: managers only.
     */
    public function destroy(Request $request, TollExpense $tollExpense): RedirectResponse
    {
        abort_unless(FuelLog::managesFleet($request->user()), 403, 'Only fleet managers can delete expenses.');

        $id     = (string) $tollExpense->getKey();
        $before = $tollExpense->toArray();

        // Deleting triggers the trip cost roll-up and removes the receipt file.
        $tollExpense->delete();

        AuditLog::record('toll_expense.deleted', 'TollExpense', $id, $before, null);

        return back()->with('success', 'Expense deleted and trip cost recalculated.');
    }

    /**
     * GET /fleet/toll-expenses/{tollExpense}/receipt
     * Streams the receipt inline after an access check, so the preview works
     * without `php artisan storage:link` and drivers cannot open others' receipts.
     */
    public function receipt(Request $request, TollExpense $tollExpense): Response
    {
        abort_unless($tollExpense->isVisibleTo($request->user()), 403);

        $disk = Storage::disk(TollExpense::RECEIPT_DISK);

        abort_if(! $tollExpense->receipt_path || ! $disk->exists($tollExpense->receipt_path), 404, 'Receipt not found.');

        return $disk->response($tollExpense->receipt_path, null, [
            'Cache-Control'          => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function driverProfileOrAbort(?User $user): Driver
    {
        abort_unless(FuelLog::isCompanyDriver($user), 403, 'Toll expenses are available to fleet managers and drivers only.');

        $driver = FuelLog::driverProfileFor($user);

        abort_if($driver === null, 403, 'Your account is not linked to a driver profile. Ask a fleet manager to link it.');

        return $driver;
    }

    /**
     * Trips that have at least one expense, for the manager's trip filter.
     *
     * @param  Collection<string, Vehicle>  $vehicles
     * @return array<string, string>  trip_id => label
     */
    private function tripFilterOptions(Collection $vehicles): array
    {
        $tripIds = array_map('strval', DB::connection('mongodb')->getCollection('toll_expenses')->distinct('trip_id'));

        $startOf = fn (Trip $trip) => $trip->actual_start_time ?? $trip->scheduled_time;

        return Trip::withTrashed()->whereIn('_id', $tripIds)->get()
            ->sortByDesc(fn (Trip $trip) => $startOf($trip)?->getTimestamp() ?? 0)
            ->mapWithKeys(fn (Trip $trip) => [
                (string) $trip->getKey() => sprintf(
                    '%s · %s · %s',
                    $startOf($trip)?->format('d M') ?? '—',
                    $vehicles->get((string) $trip->vehicle_id)?->plate_number ?? 'Unknown vehicle',
                    $trip->route_details['destination'] ?? 'Trip',
                ),
            ])
            ->all();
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

        $drivers = Driver::withTrashed()->whereIn('_id', $ids->all())->get();

        $users = User::query()
            ->whereIn('_id', $drivers->pluck('user_id')->filter()->map(fn ($id) => (string) $id)->unique()->values()->all())
            ->get()
            ->keyBy(fn (User $user) => (string) $user->getKey());

        $labels = [];

        foreach ($drivers as $driver) {
            $labels[(string) $driver->getKey()] = trim(($driver->first_name ?? '').' '.($driver->last_name ?? ''))
                ?: $users->get((string) $driver->user_id)?->name
                ?: ($driver->employee_id ?? 'Driver');
        }

        return $labels;
    }
}
