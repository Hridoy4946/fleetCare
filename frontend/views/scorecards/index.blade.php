{{-- Feature 16 — Driver scorecard leaderboard (fleet managers). Drivers are redirected to their own card. --}}
@extends('layouts.app')

@section('title', 'Driver Scorecards')
@section('page-title', 'Driver Safety & Performance Scorecards')

@section('content')
@use('App\Models\DriverScore')
@php
    $cell = fn (float $value) => match (true) {
        $value >= 90 => 'text-emerald-700',
        $value >= 70 => 'text-slate-700',
        $value >= 60 => 'text-orange-700',
        default      => 'text-red-700 font-semibold',
    };
    $thresholdLabel = rtrim(rtrim(number_format($threshold, 1), '0'), '.');
@endphp

<div class="space-y-6">

    {{-- Period and recalculation --}}
    <div class="flex flex-wrap items-end justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
        <form method="GET" action="{{ route('fleet.driver-scores.index') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="period" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Month</label>
                <input type="month" id="period" name="period" value="{{ $period }}" max="{{ DriverScore::currentPeriod() }}" required
                       class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
            </div>
            <button type="submit" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">Show</button>
        </form>

        <div class="flex flex-wrap items-center gap-3">
            @if ($lastComputed)
                <p class="text-xs text-slate-500">Last calculated {{ $lastComputed->diffForHumans() }}</p>
            @endif
            <form method="POST" action="{{ route('fleet.driver-scores.recalculate') }}">
                @csrf
                <input type="hidden" name="period" value="{{ $period }}">
                <button type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    Recalculate scores
                </button>
            </form>
        </div>
    </div>

    @error('period')
        <p class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">{{ $message }}</p>
    @enderror

    {{-- Summary --}}
    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <x-stat-card label="Drivers scored" :value="$stats['scored']" color="slate" :subtext="$periodLabel" />
        <x-stat-card label="Fleet average" :value="$stats['average'] === null ? '—' : number_format($stats['average'], 1)"
                     :color="$stats['average'] === null ? 'slate' : ($stats['average'] >= $threshold ? 'blue' : 'red')" subtext="Composite score out of 100" />
        <x-stat-card label="Dispatch warnings" :value="$stats['warnings']" :color="$stats['warnings'] > 0 ? 'red' : 'green'"
                     subtext="Below {{ $thresholdLabel }}" />
        <x-stat-card label="Grade A drivers" :value="$stats['grade_a']" color="green" subtext="Score 90 or higher" />
    </div>

    @if ($unscored > 0 && $stats['scored'] > 0)
        <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
            {{ $unscored }} {{ str('driver')->plural($unscored) }} on the roster {{ $unscored === 1 ? 'has' : 'have' }} no score for {{ $periodLabel }}.
            Recalculate to score them.
        </p>
    @endif

    {{-- Leaderboard --}}
    <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
            <h2 class="text-sm font-semibold text-slate-800">Leaderboard <span class="font-normal text-slate-500">· {{ $periodLabel }}</span></h2>
            <p class="text-xs text-slate-500">
                @foreach (DriverScore::COMPONENTS as $key => $label)
                    {{ $label }} {{ round($weights[DriverScore::COMPONENT_WEIGHT_KEYS[$key]] * 100) }}%@unless ($loop->last) · @endunless
                @endforeach
            </p>
        </div>

        @if ($scores->isEmpty())
            <div class="px-6 py-14 text-center">
                <p class="text-sm font-semibold text-slate-700">No scores for {{ $periodLabel }} yet.</p>
                <p class="mt-1 text-sm text-slate-500">Recalculate to score every driver on the roster from trips, telematics, incidents and fuel logs.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-right">#</th>
                            <th scope="col" class="px-4 py-3">Driver</th>
                            <th scope="col" class="px-4 py-3">Composite</th>
                            <th scope="col" class="px-4 py-3">Grade</th>
                            @foreach (DriverScore::COMPONENTS as $label)
                                <th scope="col" class="px-4 py-3 text-right">{{ $label }}</th>
                            @endforeach
                            <th scope="col" class="px-4 py-3 text-right">Trips</th>
                            <th scope="col" class="px-4 py-3">Dispatch</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($scores as $score)
                            @php $composite = (float) $score->composite_score; @endphp
                            <tr class="hover:bg-slate-50 {{ $score->dispatch_warning ? 'bg-red-50/50' : '' }}">
                                <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-slate-500">{{ $score->isRated() ? $loop->iteration : '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <a href="{{ route('fleet.driver-scores.show', ['driver' => $score->driver_id, 'period' => $period]) }}"
                                       class="font-semibold text-fleet-700 hover:underline">{{ $driverLabels[$score->driver_id] ?? 'Unknown driver' }}</a>
                                </td>
                                <td class="px-4 py-3">
                                    @if (! $score->isRated())
                                        <span class="text-slate-500">Not rated</span>
                                    @else
                                    <div class="flex items-center gap-3">
                                        <div class="h-2 w-28 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                                            <div class="h-full rounded-full {{ DriverScore::scoreBarColor($composite) }}" style="width: {{ $composite }}%"></div>
                                        </div>
                                        <span class="font-semibold tabular-nums text-slate-900">{{ number_format($composite, 1) }}</span>
                                    </div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($score->isRated())
                                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full text-sm font-bold {{ $score->grade_badge }}">{{ $score->grade }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                @foreach (array_keys(DriverScore::COMPONENTS) as $key)
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums {{ $score->isRated() ? $cell($score->component($key)) : 'text-slate-400' }}">{{ $score->isRated() ? number_format($score->component($key), 1) : '—' }}</td>
                                @endforeach
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-600">{{ $score->metric('total_trips') }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    @if ($score->dispatch_warning)
                                        <span class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                            Warning
                                        </span>
                                    @else
                                        <span class="text-xs text-slate-400">Clear</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
