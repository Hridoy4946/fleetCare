<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\DriverScore;
use App\Models\FuelLog;
use App\Models\User;
use App\Services\DriverScoreService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * DriverScoreController — Feature 16: driver safety and performance scorecards.
 *
 * Fleet managers see a monthly leaderboard of every driver and can recalculate
 * scores. A company driver is sent straight to their own scorecard.
 */
class DriverScoreController extends Controller
{
    /** How many months the scorecard trend shows. */
    private const HISTORY_MONTHS = 6;

    public function __construct(private readonly DriverScoreService $scores)
    {
    }

    /**
     * GET /fleet/driver-scores?period=YYYY-MM
     */
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (! FuelLog::managesFleet($user)) {
            $driver = $this->driverProfileOrAbort($user);

            return redirect()->route('fleet.driver-scores.show', array_filter([
                'driver' => (string) $driver->getKey(),
                'period' => $request->query('period'),
            ]));
        }

        $period = $this->periodFrom($request);

        $scores = DriverScore::query()
            ->forPeriod($period)
            ->get()
            ->sortByDesc(fn (DriverScore $score) => [$score->isRated(), $score->composite_score])
            ->values();
        $rated = $scores->filter(fn (DriverScore $score) => $score->isRated());

        $rosterCount = Driver::query()->count();
        $threshold   = DriverScoreService::warningThreshold();

        return view('scorecards.index', [
            'period'       => $period,
            'periodLabel'  => DriverScore::periodStart($period)->format('F Y'),
            'scores'       => $scores,
            'driverLabels' => $this->driverLabels($scores->pluck('driver_id')),
            'threshold'    => $threshold,
            'weights'      => DriverScoreService::weights(),
            'unscored'     => max(0, $rosterCount - $scores->count()),
            'lastComputed' => $scores->max('computed_at'),
            'stats'        => [
                'scored'   => $rated->count(),
                'average'  => $rated->isEmpty() ? null : round($rated->avg('composite_score'), 1),
                'warnings' => $rated->where('dispatch_warning', true)->count(),
                'grade_a'  => $rated->where('grade', 'A')->count(),
            ],
        ]);
    }

    /**
     * GET /fleet/driver-scores/{driver}?period=YYYY-MM
     *
     * When no score is saved for the month, a live preview is computed and
     * shown without being saved.
     */
    public function show(Request $request, string $driver): View
    {
        $user      = $request->user();
        $isManager = FuelLog::managesFleet($user);

        if (! $isManager) {
            $own = $this->driverProfileOrAbort($user);
            abort_unless((string) $own->getKey() === $driver, 403, 'You can only view your own scorecard.');
        }

        $profile = Driver::withTrashed()->find($driver);
        abort_if($profile === null, 404, 'Driver not found.');

        $period = $this->periodFrom($request);

        $score     = DriverScore::query()->forDriver($driver)->forPeriod($period)->first();
        $isPreview = false;

        if ($score === null) {
            $score     = new DriverScore($this->scores->compute($driver, $period));
            $isPreview = true;
        }

        $earliest = DriverScore::periodStart($period)->subMonthsNoOverflow(self::HISTORY_MONTHS - 1)->format(DriverScore::PERIOD_FORMAT);

        $history = DriverScore::query()
            ->forDriver($driver)
            ->whereBetween('period', [$earliest, $period])
            ->orderBy('period')
            ->get(['period', 'composite_score', 'grade', 'metrics'])
            ->keyBy('period');

        return view('scorecards.show', [
            'score'       => $score,
            'isPreview'   => $isPreview,
            'isManager'   => $isManager,
            'driverId'    => $driver,
            'driverLabel' => $this->driverLabels(collect([$driver]))[$driver] ?? 'Unknown driver',
            'employeeId'  => $profile->employee_id,
            'period'      => $period,
            'periodLabel' => DriverScore::periodStart($period)->format('F Y'),
            'history'     => $this->historySeries($history, $period),
            'threshold'   => DriverScoreService::warningThreshold(),
            'weights'     => DriverScoreService::weights(),
        ]);
    }

    /**
     * POST /fleet/driver-scores/recalculate — fleet managers only.
     * Body: period (YYYY-MM, not in the future), optional driver_id.
     */
    public function recalculate(Request $request): RedirectResponse
    {
        abort_unless(FuelLog::managesFleet($request->user()), 403, 'Only fleet managers can recalculate scores.');

        $validated = $request->validate([
            'period'    => [
                'required',
                'string',
                'regex:'.DriverScore::PERIOD_PATTERN,
                // YYYY-MM strings sort in calendar order.
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_string($value) && $value > DriverScore::currentPeriod()) {
                        $fail('Scores cannot be calculated for a future month.');
                    }
                },
            ],
            'driver_id' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
        ], [
            'period.regex' => 'Choose a month in YYYY-MM format.',
        ]);

        $period      = $validated['period'];
        $driverId    = $validated['driver_id'] ?? null;
        $periodLabel = DriverScore::periodStart($period)->format('F Y');

        if ($driverId !== null) {
            abort_if(Driver::query()->find($driverId) === null, 404, 'Driver not found.');

            $score = $this->scores->recalculate($driverId, $period);

            $this->audit('driver_score.recalculated', $driverId, [
                'period'          => $period,
                'composite_score' => $score->composite_score,
                'grade'           => $score->grade,
            ]);

            return redirect()
                ->route('fleet.driver-scores.show', ['driver' => $driverId, 'period' => $period])
                ->with('success', $score->isRated()
                    ? sprintf('Scorecard for %s recalculated: %.1f (grade %s).', $periodLabel, $score->composite_score, $score->grade)
                    : sprintf('Scorecard for %s recalculated: not rated, as there are no trips or incidents.', $periodLabel));
        }

        $result = $this->scores->recalculateAll($period);

        $this->audit('driver_score.recalculated_all', null, [
            'period'  => $period,
            'updated' => $result['updated'],
            'failed'  => count($result['failed']),
        ]);

        $redirect = redirect()
            ->route('fleet.driver-scores.index', ['period' => $period])
            ->with('success', "Recalculated {$result['updated']} driver ".str('scorecard')->plural($result['updated'])." for {$periodLabel}.");

        return $result['failed'] === []
            ? $redirect
            : $redirect->with('warning', count($result['failed']).' driver(s) could not be scored. Details are in the application log.');
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /** ?period=YYYY-MM, defaulting to the current month. Future months fall back to the current one. */
    private function periodFrom(Request $request): string
    {
        $period  = $request->query('period');
        $current = DriverScore::currentPeriod();

        if (! is_string($period) || ! DriverScore::isValidPeriod($period) || $period > $current) {
            return $current;
        }

        return $period;
    }

    /**
     * One entry per month, oldest first, for the trend chart. Months without a
     * saved score have a null score.
     *
     * @param  Collection<string, DriverScore>  $saved
     * @return list<array{period: string, label: string, score: ?float, grade: ?string}>
     */
    private function historySeries(Collection $saved, string $period): array
    {
        $series = [];
        $month  = DriverScore::periodStart($period)->subMonthsNoOverflow(self::HISTORY_MONTHS - 1);

        for ($i = 0; $i < self::HISTORY_MONTHS; $i++) {
            $key      = $month->format(DriverScore::PERIOD_FORMAT);
            $score    = $saved->get($key);
            $series[] = [
                'period' => $key,
                'label'  => $month->format('M'),
                'score'  => $score?->isRated() ? (float) $score->composite_score : null,
                'grade'  => $score?->isRated() ? $score->grade : null,
            ];
            $month->addMonthNoOverflow();
        }

        return $series;
    }

    private function driverProfileOrAbort(?User $user): Driver
    {
        abort_unless(FuelLog::isCompanyDriver($user), 403, 'Scorecards are available to fleet managers and drivers only.');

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

    /** Records a recalculation in the audit_logs collection. Logging never blocks the request. */
    private function audit(string $action, ?string $driverId, array $after): void
    {
        try {
            AuditLog::record($action, 'DriverScore', $driverId ?? $after['period'], null, $after);
        } catch (Throwable $e) {
            Log::warning('AuditLog::record failed for driver score event.', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
