{{-- Feature 16 — One driver's monthly scorecard: radar, weighted breakdown, raw metrics and trend. --}}
@extends('layouts.app')

@section('title', 'Scorecard · '.$driverLabel)
@section('page-title', $isManager ? 'Driver Scorecard' : 'My Scorecard')

@section('content')
@use('App\Models\DriverScore')
@use('App\Services\DriverScoreService')
@php
    $composite      = (float) $score->composite_score;
    $thresholdLabel = rtrim(rtrim(number_format($threshold, 1), '0'), '.');
    $components     = [];

    foreach (DriverScore::COMPONENTS as $key => $label) {
        $weight       = $weights[DriverScore::COMPONENT_WEIGHT_KEYS[$key]] ?? 0;
        $value        = $score->component($key);
        $components[] = [
            'key'          => $key,
            'label'        => $label,
            'score'        => $value,
            'weight'       => $weight,
            'contribution' => $value * $weight,
        ];
    }

    // Radar geometry: four axes, top / right / bottom / left.
    $cx = 160; $cy = 150; $r = 105;
    $angles = [-90, 0, 90, 180];
    $point  = function (int $i, float $value) use ($cx, $cy, $r, $angles) {
        $rad = deg2rad($angles[$i]);
        $len = $r * max(0, min(100, $value)) / 100;

        return [round($cx + cos($rad) * $len, 1), round($cy + sin($rad) * $len, 1)];
    };
    $ring = fn (float $value) => collect(range(0, 3))->map(fn ($i) => implode(',', $point($i, $value)))->implode(' ');
    $shape = collect($components)->values()->map(fn ($c, $i) => implode(',', $point($i, $c['score'])))->implode(' ');
    $labelAnchor = [
        ['x' => $cx,           'y' => $cy - $r - 14, 'anchor' => 'middle'],
        ['x' => $cx + $r + 10, 'y' => $cy + 4,       'anchor' => 'start'],
        ['x' => $cx,           'y' => $cy + $r + 22, 'anchor' => 'middle'],
        ['x' => $cx - $r - 10, 'y' => $cy + 4,       'anchor' => 'end'],
    ];
    $radarSummary = collect($components)->map(fn ($c) => $c['label'].' '.number_format($c['score'], 1))->implode(', ');
@endphp

<div class="mx-auto max-w-6xl space-y-6">

    {{-- Navigation and period --}}
    <div class="flex flex-wrap items-end justify-between gap-4">
        @if ($isManager)
            <a href="{{ route('fleet.driver-scores.index', ['period' => $period]) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-fleet-700 hover:underline">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Leaderboard
            </a>
        @else
            <span></span>
        @endif

        <form method="GET" action="{{ route('fleet.driver-scores.show', $driverId) }}" class="flex items-end gap-2">
            <div>
                <label for="period" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Month</label>
                <input type="month" id="period" name="period" value="{{ $period }}" max="{{ DriverScore::currentPeriod() }}" required
                       class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
            </div>
            <button type="submit" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Show</button>
        </form>
    </div>

    {{-- Headline --}}
    <section class="flex flex-wrap items-center justify-between gap-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">{{ $periodLabel }}</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900">{{ $driverLabel }}</h2>
            @if ($employeeId)
                <p class="mt-0.5 font-mono text-sm text-slate-500">{{ $employeeId }}</p>
            @endif
            <p class="mt-2 text-xs text-slate-500">
                @if ($isPreview)
                    Live preview, not saved yet.
                @else
                    Calculated {{ $score->computed_at?->format('d M Y, H:i') }}
                @endif
            </p>
        </div>

        <div class="flex items-center gap-5">
            @if (! $score->isRated())
            <div class="text-right">
                <p class="text-3xl font-bold text-slate-500">Not rated</p>
                <p class="text-xs text-slate-500">No trips or incidents this month.</p>
            </div>
            @else
            <div class="text-right">
                <p class="text-5xl font-bold tabular-nums text-slate-900">{{ number_format($composite, 1) }}</p>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Composite / 100</p>
            </div>
            <span class="inline-flex h-16 w-16 items-center justify-center rounded-2xl text-3xl font-black {{ DriverScore::gradeBadge((string) $score->grade) }}"
                  aria-label="Grade {{ $score->grade }}">{{ $score->grade }}</span>
            @endif
        </div>

        @if ($isManager)
            <form method="POST" action="{{ route('fleet.driver-scores.recalculate') }}" class="w-full sm:w-auto">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <input type="hidden" name="driver_id" value="{{ $driverId }}">
                <button type="submit" class="w-full rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">
                    {{ $isPreview ? 'Calculate and save' : 'Recalculate' }}
                </button>
            </form>
        @endif
    </section>

    @if ($score->dispatch_warning)
        <div class="flex gap-3 rounded-xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-200" role="alert">
            <svg class="h-5 w-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <div>
                <p class="font-semibold">Dispatch warning</p>
                <p class="mt-0.5">The composite score is below {{ $thresholdLabel }}. Dispatchers see a warning when they select this driver for a trip.</p>
            </div>
        </div>
    @endif

    @if ($score->isRated())
    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Radar --}}
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 class="text-sm font-semibold text-slate-800">Score profile</h3>
            <svg viewBox="0 0 320 300" class="mx-auto mt-2 w-full max-w-sm" role="img" aria-label="Score profile: {{ $radarSummary }}">
                @foreach ([25, 50, 75, 100] as $level)
                    <polygon points="{{ $ring($level) }}" fill="none" stroke="#e2e8f0" stroke-width="1" />
                @endforeach
                <polygon points="{{ $ring($threshold) }}" fill="none" stroke="#f87171" stroke-width="1" stroke-dasharray="4 3" />
                @foreach (range(0, 3) as $i)
                    @php [$x, $y] = $point($i, 100); @endphp
                    <line x1="{{ $cx }}" y1="{{ $cy }}" x2="{{ $x }}" y2="{{ $y }}" stroke="#e2e8f0" stroke-width="1" />
                @endforeach
                <polygon points="{{ $shape }}" fill="rgba(37, 99, 235, 0.18)" stroke="#2563eb" stroke-width="2" stroke-linejoin="round" />
                @foreach ($components as $i => $component)
                    @php [$x, $y] = $point($i, $component['score']); @endphp
                    <circle cx="{{ $x }}" cy="{{ $y }}" r="3.5" fill="#2563eb" />
                    <text x="{{ $labelAnchor[$i]['x'] }}" y="{{ $labelAnchor[$i]['y'] }}" text-anchor="{{ $labelAnchor[$i]['anchor'] }}"
                          font-size="11" font-weight="600" fill="#334155">{{ $component['label'] }}</text>
                    <text x="{{ $labelAnchor[$i]['x'] }}" y="{{ $labelAnchor[$i]['y'] + 13 }}" text-anchor="{{ $labelAnchor[$i]['anchor'] }}"
                          font-size="11" fill="#64748b">{{ number_format($component['score'], 1) }}</text>
                @endforeach
            </svg>
            <p class="mt-1 flex items-center justify-center gap-2 text-xs text-slate-500">
                <span class="inline-block h-0 w-5 border-t border-dashed border-red-400"></span> Warning line ({{ $thresholdLabel }})
            </p>
        </section>

        {{-- Weighted breakdown --}}
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 class="text-sm font-semibold text-slate-800">Weighted breakdown</h3>
            <ul class="mt-4 space-y-5">
                @foreach ($components as $component)
                    <li>
                        <div class="flex items-baseline justify-between gap-2 text-sm">
                            <span class="font-medium text-slate-800">{{ $component['label'] }}
                                <span class="text-xs font-normal text-slate-500">· {{ round($component['weight'] * 100) }}%</span>
                            </span>
                            <span class="tabular-nums text-slate-900">{{ number_format($component['score'], 1) }}</span>
                        </div>
                        <div class="mt-1.5 h-2.5 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                            <div class="h-full rounded-full {{ DriverScore::scoreBarColor($component['score']) }}" style="width: {{ $component['score'] }}%"></div>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Adds {{ number_format($component['contribution'], 1) }} of {{ number_format($component['weight'] * 100, 1) }} possible points</p>
                    </li>
                @endforeach
            </ul>
            <div class="mt-5 flex items-baseline justify-between border-t border-slate-200 pt-3 text-sm">
                <span class="font-semibold text-slate-800">Composite</span>
                <span class="font-bold tabular-nums text-slate-900">{{ number_format($composite, 1) }}</span>
            </div>
        </section>
    </div>
    @endif

    {{-- What the score is built from --}}
    <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <h3 class="text-sm font-semibold text-slate-800">Activity in {{ $periodLabel }}</h3>
        <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ([
                ['Delivered trips', $score->metric('total_trips'), null],
                ['On time', $score->metric('on_time_trips'), number_format($score->metric('on_time_rate', 100), 1).'%'],
                ['Speeding events', $score->metric('speeding_events'), '−'.DriverScoreService::TELEMATICS_PENALTIES['speeding'].' each'],
                ['Harsh braking', $score->metric('harsh_braking_events'), '−'.DriverScoreService::TELEMATICS_PENALTIES['harsh_braking'].' each'],
                ['Incidents', $score->metric('incident_count'), 'Counted against the driver'],
                ['Fuel shortfall', number_format($score->metric('avg_fuel_deviation_percent'), 1).'%', 'Avg. below km/L baseline'],
            ] as [$label, $value, $note])
                <div class="rounded-lg bg-slate-50 p-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</dt>
                    <dd class="mt-1 text-2xl font-bold tabular-nums text-slate-900">{{ $value }}</dd>
                    @if ($note)
                        <dd class="text-xs text-slate-500">{{ $note }}</dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Trend --}}
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 class="text-sm font-semibold text-slate-800">Last {{ count($history) }} months</h3>
            <div class="mt-4 flex h-40 items-end gap-3">
                @foreach ($history as $month)
                    <div class="flex h-full flex-1 flex-col items-center justify-end gap-1">
                        @if ($month['score'] !== null)
                            <span class="text-xs font-semibold tabular-nums text-slate-700">{{ number_format($month['score'], 0) }}</span>
                            <div class="w-full rounded-t-md {{ DriverScore::scoreBarColor($month['score']) }} {{ $month['period'] === $period ? 'ring-2 ring-offset-1 ring-slate-400' : '' }}"
                                 style="height: {{ max(2, $month['score']) }}%"
                                 title="{{ $month['period'] }}: {{ number_format($month['score'], 1) }} (grade {{ $month['grade'] }})"></div>
                        @else
                            <span class="text-xs text-slate-400">—</span>
                            <div class="h-1 w-full rounded bg-slate-100" title="{{ $month['period'] }}: not calculated"></div>
                        @endif
                        <span class="text-xs {{ $month['period'] === $period ? 'font-semibold text-slate-800' : 'text-slate-500' }}">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Scoring rules --}}
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 class="text-sm font-semibold text-slate-800">How the score works</h3>
            <ul class="mt-3 space-y-2 text-sm text-slate-600">
                <li><span class="font-medium text-slate-800">Telematics:</span> starts at 100, loses {{ DriverScoreService::TELEMATICS_PENALTIES['speeding'] }} per speeding event and {{ DriverScoreService::TELEMATICS_PENALTIES['harsh_braking'] }} per harsh braking event.</li>
                <li><span class="font-medium text-slate-800">On-time delivery:</span> share of delivered trips finished by their scheduled end. 100 when there were no trips.</li>
                <li><span class="font-medium text-slate-800">Incident record:</span> starts at 100, loses {{ DriverScoreService::INCIDENT_PENALTIES['collision'] }} per collision, {{ DriverScoreService::INCIDENT_PENALTIES['near_miss'] }} per near miss and {{ DriverScoreService::INCIDENT_PENALTIES['breakdown'] }} per breakdown. Incidents closed with the driver not at fault are not counted.</li>
                <li><span class="font-medium text-slate-800">Fuel efficiency:</span> starts at 100, loses {{ DriverScoreService::FUEL_PENALTY_PER_PERCENT }} per percentage point that km/L fell below the vehicle's average.</li>
                <li class="pt-1 text-xs text-slate-500">Grades: A 90+, B 80+, C 70+, D 60+, F below 60. Every component is kept between 0 and 100.</li>
            </ul>
        </section>
    </div>
</div>
@endsection
