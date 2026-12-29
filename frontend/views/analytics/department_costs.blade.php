{{-- Department cost breakdown: AnalyticsController@departmentCosts passes $fuelByDept, $maintenanceByDept, $from, $to. --}}
@extends('layouts.app')

@section('title', 'Department Costs')
@section('page-title', 'Department Cost Breakdown')

@section('content')
@php
    $departments = collect($fuelByDept->keys())->merge($maintenanceByDept->keys())->unique()
        ->map(fn ($name) => [
            'name'        => $name,
            'fuel'        => (float) ($fuelByDept[$name] ?? 0),
            'maintenance' => (float) ($maintenanceByDept[$name] ?? 0),
        ])
        ->map(fn ($row) => $row + ['total' => $row['fuel'] + $row['maintenance']])
        ->sortByDesc('total')
        ->values();

    $fuelTotal        = $departments->sum('fuel');
    $maintenanceTotal = $departments->sum('maintenance');
    $grandTotal       = $fuelTotal + $maintenanceTotal;
    $isManager        = in_array(auth()->user()?->role, config('motiur.roles.fleet_manager', []), true);
@endphp

<div class="space-y-6">
    <form method="GET" action="{{ route('analytics.department-costs') }}"
          class="flex flex-wrap items-end gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
        <div>
            <label for="from" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">From</label>
            <input type="date" id="from" name="from" value="{{ $from->format('Y-m-d') }}"
                   class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
        </div>
        <div>
            <label for="to" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">To</label>
            <input type="date" id="to" name="to" value="{{ $to->format('Y-m-d') }}"
                   class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">
        </div>
        <button type="submit" class="rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">Apply dates</button>
        @if ($isManager)
            <a href="{{ route('fleet.analytics.index', ['start_date' => $from->format('Y-m-d'), 'end_date' => $to->format('Y-m-d')]) }}"
               class="ml-auto text-sm font-semibold text-fleet-700 hover:underline">Full cost &amp; CPK dashboard →</a>
        @endif
    </form>

    <p class="text-sm text-slate-600">
        Fuel purchases and closed work-order costs posted between {{ $from->format('d M Y') }} and {{ $to->format('d M Y') }},
        grouped by each vehicle's department. Vehicles without a department are listed as Unknown.
    </p>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-stat-card label="Total cost" :value="'৳ '.number_format($grandTotal, 0)" color="blue" :subtext="$departments->count().' '.str('department')->plural($departments->count())" />
        <x-stat-card label="Fuel" :value="'৳ '.number_format($fuelTotal, 0)" color="amber" />
        <x-stat-card label="Maintenance" :value="'৳ '.number_format($maintenanceTotal, 0)" color="green" />
    </div>

    <x-data-table :headers="['Department', 'Fuel (৳)', 'Maintenance (৳)', 'Total (৳)', 'Share of total']">
        @forelse ($departments as $row)
            <tr class="text-sm hover:bg-slate-50">
                <td class="px-4 py-3 font-semibold text-slate-800">{{ $row['name'] }}</td>
                <td class="px-4 py-3 tabular-nums">{{ number_format($row['fuel'], 2) }}</td>
                <td class="px-4 py-3 tabular-nums">{{ number_format($row['maintenance'], 2) }}</td>
                <td class="px-4 py-3 font-bold tabular-nums">{{ number_format($row['total'], 2) }}</td>
                <td class="px-4 py-3">
                    @php $share = $grandTotal > 0 ? $row['total'] / $grandTotal * 100 : 0; @endphp
                    <div class="flex items-center gap-3">
                        <div class="h-2 w-28 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                            <div class="h-full rounded-full bg-fleet-600" style="width: {{ round($share, 1) }}%"></div>
                        </div>
                        <span class="tabular-nums text-slate-600">{{ number_format($share, 1) }}%</span>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="px-4 py-8 text-center text-slate-400">No fuel or maintenance costs in this period.</td>
            </tr>
        @endforelse
    </x-data-table>
</div>
@endsection
