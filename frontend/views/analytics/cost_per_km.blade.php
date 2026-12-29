@extends('layouts.app')

@section('title', 'Cost Per KM')
@section('page-title', 'Cost Per Kilometer Report')

@section('content')

<div class="space-y-6">
<form class="flex gap-3" method="GET"><label>From <input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="border p-2"></label><label>To <input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="border p-2"></label><button class="bg-blue-700 text-white rounded p-2">Apply dates</button></form>
<p class="text-sm text-slate-600">Cost per km includes fuel purchases, closed maintenance costs posted in this period, tire costs, and toll/parking expenses. Maintenance parts are already included in work-order costs; receipts are not counted again. Distance comes from fuel-log odometer readings, or completed trips for months without them. No distance means no cost/km ratio.</p>
    <div class="grid grid-cols-3 gap-4">
        <x-stat-card label="Total Distance" :value="number_format($fleetAggregate['total_km'], 0) . ' km'" color="blue" />
        <x-stat-card label="Total Fuel Cost" :value="'৳ ' . number_format($fleetAggregate['total_fuel_cost'], 0)" color="amber" />
        <x-stat-card label="Fleet Cost / KM" :value="$fleetAggregate['fleet_cost_per_km'] ? '৳ ' . number_format($fleetAggregate['fleet_cost_per_km'], 2) : '—'" color="green" />
    </div>

    <x-data-table :headers="['Vehicle', 'Department', 'Distance (km)', 'Fuel Cost (৳)', 'Maintenance (৳)', 'Tires (৳)', 'Tolls / parking (৳)', 'Cost / KM (৳)', 'km/L']">
        @forelse($summary as $row)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 font-mono font-semibold">{{ $row['vehicle']->plate_number }}</td>
            <td class="px-4 py-3">{{ $row['vehicle']->department }}</td>
            <td class="px-4 py-3">{{ number_format($row['total_km'], 1) }}</td>
            <td class="px-4 py-3">{{ number_format($row['total_fuel_cost'], 2) }}</td>
            <td class="px-4 py-3">{{ number_format($row['maintenance_cost'],2) }}</td>
            <td class="px-4 py-3">{{ number_format($row['tire_cost'],2) }}</td>
            <td class="px-4 py-3">{{ number_format($row['road_cost'],2) }}</td>
            <td class="px-4 py-3 font-bold">{{ $row['cost_per_km'] ? number_format($row['cost_per_km'], 2) : '—' }}</td>
            <td class="px-4 py-3">{{ $row['km_per_litre'] ? number_format($row['km_per_litre'], 2) : '—' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="9" class="px-4 py-8 text-center text-slate-400">No telemetry or fuel logs available.</td>
        </tr>
        @endforelse
    </x-data-table>
</div>
@endsection
