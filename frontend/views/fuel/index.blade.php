{{-- Feature 7 — Fuel consumption ledger. Managers: desktop dashboard. Drivers: mobile list of own fills. --}}
@extends('layouts.app')

@section('title', $isManager ? 'Fuel Ledger' : 'My Fuel Logs')
@section('page-title', $isManager ? 'Fuel Ledger & Anomalies' : 'My Fuel Logs')

@section('content')
@php
    $plate = fn ($vehicleId) => $vehicles->get((string) $vehicleId)?->plate_number ?? 'Unknown vehicle';
    $km    = fn ($value, $decimals = 1) => $value === null ? '—' : number_format($value, $decimals);
@endphp

@if ($isManager)
    {{-- =============================================================
         FLEET MANAGER VIEW (desktop-first)
    ============================================================= --}}
    <div class="space-y-6">

        {{-- AC2: Active fuel anomalies banner --}}
        @if ($activeAnomalyCount > 0)
            <section class="rounded-xl border border-red-200 bg-red-50 p-5 shadow-sm" aria-labelledby="anomaly-banner-title">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <svg class="mt-0.5 h-6 w-6 flex-shrink-0 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <div>
                            <h2 id="anomaly-banner-title" class="text-base font-semibold text-red-800">
                                {{ $activeAnomalyCount }} active fuel {{ \Illuminate\Support\Str::plural('anomaly', $activeAnomalyCount) }}
                            </h2>
                            <p class="text-sm text-red-700">
                                Fills in the last {{ $activeAnomalyDays }} days whose km/L differs from the vehicle's
                                {{ $window }}-fill moving average by more than {{ rtrim(rtrim(number_format($tolerance, 1), '0'), '.') }}%.
                            </p>
                        </div>
                    </div>

                    <a href="{{ request()->fullUrlWithQuery(['anomaly' => $anomalyOnly ? null : 1, 'page' => null]) }}"
                       class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold shadow-sm transition
                              {{ $anomalyOnly ? 'bg-white text-red-700 ring-1 ring-red-300 hover:bg-red-100' : 'bg-red-600 text-white hover:bg-red-700' }}">
                        {{ $anomalyOnly ? 'Show all logs' : 'Show anomalies only' }}
                    </a>
                </div>

                <ul class="mt-4 divide-y divide-red-100 rounded-lg bg-white/70 ring-1 ring-red-100">
                    @foreach ($recentAnomalies as $anomaly)
                        <li class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 px-4 py-2.5 text-sm">
                            <span class="font-semibold text-slate-800">{{ $plate($anomaly->vehicle_id) }}</span>
                            <span class="text-slate-500">{{ $anomaly->logged_at?->format('d M Y, H:i') }}</span>
                            <span class="text-slate-600">{{ $driverLabels[(string) $anomaly->driver_id] ?? 'Unknown driver' }}</span>
                            <span class="font-medium text-red-700">{{ $anomaly->anomaly_reason }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @else
            <section class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-3 text-sm text-emerald-800">
                <span>No active fuel anomalies in the last {{ $activeAnomalyDays }} days.</span>
                @if ($anomalyOnly)
                    <a href="{{ request()->fullUrlWithQuery(['anomaly' => null, 'page' => null]) }}" class="font-semibold underline">Show all logs</a>
                @endif
            </section>
        @endif

        @if ($unauditedCount > 0)
            <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-800">
                {{ $unauditedCount }} imported {{ \Illuminate\Support\Str::plural('log', $unauditedCount) }} have no efficiency figures yet.
                Run <code class="rounded bg-amber-100 px-1">php artisan fleet:check-fuel-anomalies</code> to audit them.
            </p>
        @endif

        {{-- KPIs for the current month --}}
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            <x-stat-card label="Fills this month" :value="number_format($stats['month_fills'])" color="blue" />
            <x-stat-card label="Fuel spend this month" :value="'BDT '.number_format($stats['month_cost'])" color="purple"
                         :subtext="number_format($stats['month_liters'], 1).' L purchased'" />
            <x-stat-card label="Fleet avg efficiency" :value="$stats['month_avg_efficiency'] === null ? '—' : number_format($stats['month_avg_efficiency'], 2).' km/L'" color="green" subtext="Fills this month" />
            <x-stat-card label="Active anomalies" :value="$activeAnomalyCount" :color="$activeAnomalyCount > 0 ? 'red' : 'slate'"
                         :subtext="'Last '.$activeAnomalyDays.' days'" />
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('fleet.fuel-logs.index') }}"
              class="flex flex-wrap items-end gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <div class="min-w-[14rem] flex-1">
                <label for="filter-vehicle" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Vehicle</label>
                <select id="filter-vehicle" name="vehicle_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
                    <option value="">All vehicles</option>
                    @foreach ($vehicles as $id => $vehicle)
                        <option value="{{ $id }}" @selected(($filters['vehicle_id'] ?? null) === $id)>
                            {{ $vehicle->plate_number }} · {{ $vehicle->make }} {{ $vehicle->model }}
                            @isset($efficiency[$id]['avg_efficiency'])
                                ({{ number_format($efficiency[$id]['avg_efficiency'], 2) }} km/L avg)
                            @endisset
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-from" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">From</label>
                <input id="filter-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"
                       class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
            </div>
            <div>
                <label for="filter-to" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">To</label>
                <input id="filter-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"
                       class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
            </div>
            <label class="flex items-center gap-2 pb-2 text-sm font-medium text-slate-700">
                <input type="checkbox" name="anomaly" value="1" @checked($anomalyOnly)
                       class="h-4 w-4 rounded border-slate-300 text-red-600 focus:ring-red-500">
                Anomalies only
            </label>
            <div class="flex gap-2">
                <button type="submit" class="rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">Apply</button>
                <a href="{{ route('fleet.fuel-logs.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50">Reset</a>
            </div>
            <a href="{{ route('fleet.fuel-logs.create') }}"
               class="ml-auto inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Log fuel
            </a>
        </form>

        <div class="grid gap-6 xl:grid-cols-4">
            {{-- Ledger --}}
            <section class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200 xl:col-span-3">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-800">
                        {{ $anomalyOnly ? 'Flagged fills' : 'All fills' }}
                        <span class="font-normal text-slate-500">· {{ number_format($logs->total()) }} {{ \Illuminate\Support\Str::plural('record', $logs->total()) }}</span>
                    </h2>
                    <p class="text-xs text-slate-500">Rows in red deviate more than {{ rtrim(rtrim(number_format($tolerance, 1), '0'), '.') }}% from the moving average.</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th scope="col" class="px-4 py-3">Logged</th>
                                <th scope="col" class="px-4 py-3">Vehicle</th>
                                <th scope="col" class="px-4 py-3">Driver</th>
                                <th scope="col" class="px-4 py-3 text-right">Odometer</th>
                                <th scope="col" class="px-4 py-3 text-right">Distance</th>
                                <th scope="col" class="px-4 py-3 text-right">Litres</th>
                                <th scope="col" class="px-4 py-3 text-right">Cost (BDT)</th>
                                <th scope="col" class="px-4 py-3 text-right">km/L</th>
                                <th scope="col" class="px-4 py-3 text-right">Moving avg</th>
                                <th scope="col" class="px-4 py-3 text-right">Deviation</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($logs as $log)
                                <tr class="{{ $log->is_anomaly ? 'bg-red-50 hover:bg-red-100' : 'hover:bg-slate-50' }}"
                                    @if ($log->is_anomaly) title="{{ $log->anomaly_reason }}" @endif>
                                    <td class="whitespace-nowrap px-4 py-3 {{ $log->is_anomaly ? 'border-l-4 border-red-500' : 'border-l-4 border-transparent' }}">
                                        <div class="font-medium text-slate-800">{{ $log->logged_at?->format('d M Y') ?? '—' }}</div>
                                        <div class="text-xs text-slate-500">{{ $log->logged_at?->format('H:i') }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <a href="{{ route('fleet.fuel-logs.index', ['vehicle_id' => $log->vehicle_id]) }}"
                                           class="font-medium text-fleet-700 hover:underline">{{ $plate($log->vehicle_id) }}</a>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $driverLabels[(string) $log->driver_id] ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $km($log->odometer) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $log->distance_delta === null ? '—' : $km($log->distance_delta).' km' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $km($log->liters, 2) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $km($log->cost, 2) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums {{ $log->is_anomaly ? 'text-red-700' : 'text-slate-800' }}">{{ $km($log->efficiency_km_per_l, 2) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-500">{{ $km($log->moving_avg_efficiency, 2) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums {{ $log->is_anomaly ? 'font-semibold text-red-700' : 'text-slate-500' }}">
                                        {{ $log->deviation_percent === null ? '—' : ($log->anomaly_direction === 'low' ? '−' : ($log->anomaly_direction === 'high' ? '+' : '')).number_format($log->deviation_percent, 1).'%' }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        @if ($log->is_anomaly)
                                            <span class="inline-flex rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">
                                                Anomaly{{ $log->anomaly_direction ? ' · '.$log->anomaly_direction : '' }}
                                            </span>
                                        @elseif ($log->audited_at === null)
                                            <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">Unaudited</span>
                                        @elseif ($log->efficiency_km_per_l === null)
                                            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">First fill</span>
                                        @elseif ($log->moving_avg_efficiency === null)
                                            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Building baseline</span>
                                        @else
                                            <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">Normal</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="px-4 py-10 text-center text-sm text-slate-500">
                                        {{ $anomalyOnly ? 'No flagged fills match these filters.' : 'No fuel logs match these filters.' }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($logs->hasPages())
                    <div class="border-t border-slate-200 px-5 py-3">{{ $logs->links() }}</div>
                @endif
            </section>

            {{-- Vehicle efficiency --}}
            <aside class="self-start overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-800">Vehicle efficiency</h2>
                    <p class="text-xs text-slate-500">All-time average km/L. Select a vehicle to filter the ledger.</p>
                </div>
                <ul class="divide-y divide-slate-100">
                    @forelse (collect($efficiency)->sortByDesc('anomalies') as $vehicleId => $row)
                        <li>
                            <a href="{{ route('fleet.fuel-logs.index', ['vehicle_id' => $vehicleId]) }}"
                               class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-slate-50
                                      {{ ($filters['vehicle_id'] ?? null) === $vehicleId ? 'bg-fleet-50' : '' }}">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-slate-800">{{ $plate($vehicleId) }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ $row['fills'] }} {{ \Illuminate\Support\Str::plural('fill', $row['fills']) }}
                                        · latest {{ $km($row['latest_efficiency'], 2) }} km/L
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-semibold tabular-nums text-slate-800">{{ $km($row['avg_efficiency'], 2) }}</p>
                                    @if ($row['anomalies'] > 0)
                                        <p class="text-xs font-semibold text-red-600">{{ $row['anomalies'] }} flagged</p>
                                    @endif
                                </div>
                            </a>
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-slate-500">No fills recorded yet.</li>
                    @endforelse
                </ul>
            </aside>
        </div>
    </div>
@else
    {{-- =============================================================
         COMPANY DRIVER VIEW (mobile-first, own logs only)
    ============================================================= --}}
    <div class="mx-auto max-w-lg space-y-5">
        <a href="{{ route('fleet.fuel-logs.create') }}"
           class="flex h-14 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 text-lg font-semibold text-white shadow-md active:bg-emerald-700">
            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Log a fuel fill
        </a>

        <div class="grid grid-cols-3 gap-3 text-center">
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                <p class="text-xl font-bold text-slate-800">{{ $stats['month_fills'] }}</p>
                <p class="text-xs text-slate-500">Fills this month</p>
            </div>
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                <p class="text-xl font-bold text-slate-800">{{ number_format($stats['month_liters'], 0) }} L</p>
                <p class="text-xs text-slate-500">Litres</p>
            </div>
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                <p class="text-xl font-bold text-slate-800">{{ number_format($stats['month_cost'], 0) }}</p>
                <p class="text-xs text-slate-500">BDT spent</p>
            </div>
        </div>

        @if ($lastFill)
            <p class="text-sm text-slate-600">
                Last fill: <span class="font-semibold">{{ $plate($lastFill->vehicle_id) }}</span>
                at {{ $km($lastFill->odometer) }} km, {{ $lastFill->logged_at?->diffForHumans() }}.
            </p>
        @endif

        <ul class="space-y-3">
            @forelse ($logs as $log)
                <li class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="font-semibold text-slate-800">{{ $plate($log->vehicle_id) }}</p>
                        <p class="text-xs text-slate-500">{{ $log->logged_at?->format('d M Y, H:i') }}</p>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">Litres</dt>
                            <dd class="font-medium tabular-nums">{{ $km($log->liters, 2) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Cost</dt>
                            <dd class="font-medium tabular-nums">{{ $km($log->cost, 0) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Odometer</dt>
                            <dd class="font-medium tabular-nums">{{ $km($log->odometer, 0) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Distance</dt>
                            <dd class="font-medium tabular-nums">{{ $log->distance_delta === null ? '—' : $km($log->distance_delta).' km' }}</dd>
                        </div>
                        <div class="col-span-2">
                            <dt class="text-xs text-slate-500">Efficiency</dt>
                            <dd class="font-medium tabular-nums">{{ $log->efficiency_km_per_l === null ? 'First fill' : $km($log->efficiency_km_per_l, 2).' km/L' }}</dd>
                        </div>
                    </dl>
                </li>
            @empty
                <li class="rounded-xl bg-white p-6 text-center text-sm text-slate-500 shadow-sm ring-1 ring-slate-200">
                    You have not logged any fuel yet.
                </li>
            @endforelse
        </ul>

        @if ($logs->hasPages())
            <div>{{ $logs->links() }}</div>
        @endif
    </div>
@endif
@endsection
