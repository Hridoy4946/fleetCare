@extends('layouts.app')

@section('title', 'Cost per Kilometre')
@section('page-title', 'Cost per Kilometre Report')

@section('content')
<div class="space-y-5">

    {{-- Date range filter --}}
    <form method="GET" action="{{ route('analytics.cost-per-km') }}"
          class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 px-5 py-4 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">From</label>
            <input type="date" name="from" value="{{ $from->toDateString() }}"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">To</label>
            <input type="date" name="to" value="{{ $to->toDateString() }}"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <button type="submit"
                class="px-4 py-2 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
            Apply Filter
        </button>
    </form>

    {{-- Fleet Aggregate Summary --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <x-stat-card label="Fleet Total KM"
                     :value="number_format($fleetAggregate['total_km'], 0) . ' km'"
                     color="blue" />
        <x-stat-card label="Total Fuel Cost"
                     :value="'৳ ' . number_format($fleetAggregate['total_fuel_cost'], 0)"
                     color="amber" />
        <x-stat-card label="Total Litres"
                     :value="number_format($fleetAggregate['total_litres'], 0) . ' L'"
                     color="slate" />
        <x-stat-card label="Fleet Cost / KM"
                     :value="$fleetAggregate['fleet_cost_per_km'] ? '৳ ' . number_format($fleetAggregate['fleet_cost_per_km'], 2) : '—'"
                     color="green" />
    </div>

    {{-- Per-Vehicle Table --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5">
        <h3 class="font-semibold text-slate-800 mb-4">Vehicle-Level Breakdown</h3>
        <x-data-table :headers="['Vehicle', 'Department', 'Total KM', 'Fuel Cost (৳)', 'Litres', 'Cost / KM (৳)', 'Avg km/L']">
            @forelse($summary as $row)
            <tr class="hover:bg-slate-50 transition text-sm">
                <td class="px-4 py-3">
                    <a href="{{ route('vehicles.show', $row['vehicle']) }}"
                       class="font-mono font-semibold text-fleet-700 hover:underline">
                        {{ $row['vehicle']->plate_number }}
                    </a>
                    <p class="text-xs text-slate-400">{{ $row['vehicle']->make }} {{ $row['vehicle']->model }}</p>
                </td>
                <td class="px-4 py-3 text-slate-600">{{ $row['vehicle']->department }}</td>
                <td class="px-4 py-3 tabular-nums text-slate-700">{{ number_format($row['total_km'], 1) }}</td>
                <td class="px-4 py-3 tabular-nums text-slate-700">{{ number_format($row['total_fuel_cost'], 2) }}</td>
                <td class="px-4 py-3 tabular-nums text-slate-700">{{ number_format($row['total_litres'], 2) }}</td>
                <td class="px-4 py-3 tabular-nums font-semibold
                    {{ $row['cost_per_km'] && $row['cost_per_km'] > ($fleetAggregate['fleet_cost_per_km'] * 1.2) ? 'text-red-600' : 'text-slate-800' }}">
                    {{ $row['cost_per_km'] ? number_format($row['cost_per_km'], 2) : '—' }}
                </td>
                <td class="px-4 py-3 tabular-nums text-slate-700">
                    {{ $row['km_per_litre'] ? number_format($row['km_per_litre'], 2) : '—' }}
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-sm">
                    No data available for the selected period.
                </td>
            </tr>
            @endforelse
        </x-data-table>
    </div>

    <p class="text-xs text-slate-400 text-right">
        Period: {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}
        &nbsp;&middot;&nbsp; Currency: BDT (৳)
        &nbsp;&middot;&nbsp; Vehicles highlighted in red exceed fleet average by 20%+
    </p>

</div>
@endsection

