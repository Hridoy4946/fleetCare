<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResolveIncidentRequest;
use App\Http\Requests\StoreIncidentRequest;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\FuelLog;
use App\Models\Incident;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\TripCostService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * IncidentController — Feature 13: incident and accident log with photo proof.
 *
 * Drivers report incidents (1–5 photos) and follow their own reports.
 * Fleet managers see every incident and move it through
 * open → under_investigation → closed.
 */
class IncidentController extends Controller
{
    public function __construct(private readonly TripCostService $trips)
    {
    }

    /**
     * GET /fleet/incidents
     * Filters: status, severity, category, vehicle_id.
     */
    public function index(Request $request): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);

        if (! $isManager) {
            $this->driverProfileOrAbort($user);
        }

        $filters = $request->validate([
            'status'     => ['nullable', Rule::in(array_keys(Incident::STATUSES))],
            'severity'   => ['nullable', Rule::in(array_keys(Incident::SEVERITIES))],
            'category'   => ['nullable', Rule::in(array_keys(Incident::CATEGORIES))],
            'vehicle_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
        ]);

        $query = Incident::query()->visibleTo($user);

        foreach (['status', 'severity', 'category', 'vehicle_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $incidents = $query->orderByDesc('occurred_at')->paginate(20)->withQueryString();

        $vehicles = Vehicle::withTrashed()->orderBy('plate_number')->get()
            ->keyBy(fn (Vehicle $vehicle) => (string) $vehicle->getKey());

        $view = [
            'incidents' => $incidents,
            'vehicles'  => $vehicles,
            'filters'   => $filters,
            'isManager' => $isManager,
        ];

        if ($isManager) {
            $view['counts'] = [
                'open'                => Incident::query()->ofStatus(Incident::STATUS_OPEN)->count(),
                'under_investigation' => Incident::query()->ofStatus(Incident::STATUS_UNDER_INVESTIGATION)->count(),
                'critical_active'     => Incident::query()->active()->whereIn('severity', ['severe', 'critical'])->count(),
                'closed_this_month'   => Incident::query()->ofStatus(Incident::STATUS_CLOSED)
                    ->where('updated_at', '>=', now()->startOfMonth())->count(),
            ];
            $view['driverLabels'] = $this->driverLabels($incidents->getCollection()->pluck('driver_id'));
        }

        return view('incidents.index', $view);
    }

    /**
     * GET /fleet/incidents/create
     */
    public function create(Request $request): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);
        $driver    = $isManager ? null : $this->driverProfileOrAbort($user);

        // In-progress trips plus recently completed ones (same window as Feature 8).
        $trips = $this->trips->allocatableTrips($driver ? (string) $driver->getKey() : null);

        $vehicles = Vehicle::query()->orderBy('plate_number')->get();

        $drivers = $isManager
            ? Driver::query()->where('status', Driver::STATUS_ACTIVE)->orderBy('employee_id')->get()
            : collect();

        $currentTrip = $driver ? $trips->firstWhere('status', Trip::STATUS_IN_PROGRESS) : null;

        return view('incidents.create', [
            'isManager'    => $isManager,
            'vehicles'     => $vehicles,
            'drivers'      => $drivers,
            'driverLabels' => $this->driverLabels(
                $drivers->map(fn (Driver $d) => (string) $d->getKey())->merge($trips->pluck('driver_id'))
            ),
            'trips'        => $trips,
            'currentTrip'  => $currentTrip,
        ]);
    }

    /**
     * POST /fleet/incidents
     */
    public function store(StoreIncidentRequest $request): RedirectResponse
    {
        $reference = Incident::nextReferenceCode();
        $directory = Incident::photoDirectory($reference);
        $disk      = Storage::disk(Incident::PHOTO_DISK);

        try {
            $photos = [];

            foreach ($request->file('photos', []) as $file) {
                $photos[] = [
                    'path'          => $file->store($directory, Incident::PHOTO_DISK),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 150),
                    'uploaded_at'   => now()->toIso8601String(),
                ];
            }

            $incident = Incident::create($request->incidentData() + [
                'reference_code' => $reference,
                'photos'         => $photos,
                'status'         => Incident::STATUS_OPEN,
                'investigation'  => null,
                'status_history' => [],
            ]);
        } catch (Throwable $e) {
            $disk->deleteDirectory($directory);

            throw $e;
        }

        $this->audit('incident.reported', $incident, [], [
            'reference_code' => $incident->reference_code,
            'severity'       => $incident->severity,
            'category'       => $incident->category,
            'status'         => $incident->status,
        ]);

        return redirect()
            ->route('fleet.incidents.show', $incident)
            ->with('success', "Incident {$incident->reference_code} reported. A fleet manager has been notified through the incident console.");
    }

    /**
     * GET /fleet/incidents/{incident}
     */
    public function show(Request $request, Incident $incident): View
    {
        abort_unless($incident->isVisibleTo($request->user()), 403);

        return view('incidents.show', [
            'incident'    => $incident,
            'isManager'   => FuelLog::managesFleet($request->user()),
            'vehicle'     => Vehicle::withTrashed()->find($incident->vehicle_id),
            'trip'        => $incident->trip_id ? Trip::withTrashed()->find($incident->trip_id) : null,
            'driverLabel' => $this->driverLabels(collect([$incident->driver_id]))[(string) $incident->driver_id] ?? 'Unknown driver',
            'reporter'    => $incident->reported_by ? User::find($incident->reported_by)?->name : null,
        ]);
    }

    /**
     * PATCH /fleet/incidents/{incident}/status — fleet managers only.
     */
    public function updateStatus(ResolveIncidentRequest $request, Incident $incident): RedirectResponse
    {
        $before = ['status' => $incident->status];

        try {
            $incident->transitionTo(
                $request->validated('status'),
                $request->user(),
                $request->note(),
                $request->driverAtFault(),
            );
        } catch (LogicException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        $this->audit('incident.status_changed', $incident, $before, [
            'status'          => $incident->status,
            'note'            => $request->note(),
            'driver_at_fault' => $incident->investigation['driver_at_fault'] ?? null,
        ]);

        return redirect()
            ->route('fleet.incidents.show', $incident)
            ->with('success', "{$incident->reference_code} is now {$incident->status_label}.");
    }

    /**
     * GET /fleet/incidents/{incident}/photos/{index}
     * Streams one photo after an access check, so drivers cannot open other
     * drivers' photos and no `storage:link` is needed.
     */
    public function photo(Request $request, Incident $incident, int $index): Response
    {
        abort_unless($incident->isVisibleTo($request->user()), 403);

        $path = $incident->photos[$index]['path'] ?? null;
        $disk = Storage::disk(Incident::PHOTO_DISK);

        abort_if($path === null || ! $disk->exists($path), 404, 'Photo not found.');

        return $disk->response($path, null, [
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Records an incident event. Uses Member 1's App\Services\AuditLogger when
     * it exists; otherwise writes to laravel.log and to the audit_logs
     * collection used by Features 7 and 8. Logging never blocks the request.
     */
    private function audit(string $action, Incident $incident, array $before, array $after): void
    {
        $id = (string) $incident->getKey();

        if (class_exists(\App\Services\AuditLogger::class)) {
            try {
                $logger = app(\App\Services\AuditLogger::class);

                if (method_exists($logger, 'log')) {
                    $logger->log($action, 'Incident', $id, $before, $after);

                    return;
                }
            } catch (Throwable $e) {
                Log::warning('AuditLogger failed; using fallback logging.', ['action' => $action, 'error' => $e->getMessage()]);
            }
        }

        Log::info("FleetCare {$action}", [
            'incident_id'    => $id,
            'reference_code' => $incident->reference_code,
            'actor_id'       => (string) auth()->id(),
            'before'         => $before,
            'after'          => $after,
        ]);

        try {
            AuditLog::record($action, 'Incident', $id, $before ?: null, $after);
        } catch (Throwable $e) {
            Log::warning('AuditLog::record failed for incident event.', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    private function driverProfileOrAbort(?User $user): Driver
    {
        abort_unless(FuelLog::isCompanyDriver($user), 403, 'Incident reports are available to fleet managers and drivers only.');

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
