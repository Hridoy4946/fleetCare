@extends('layouts.app')

@section('title', 'Fuel Efficiency')
@section('page-title', 'Fuel Efficiency Report')

@section('content')
<div class="space-y-6">
    <form method="GET" class="flex flex-wrap gap-3">
        <label>From
            <input type="date" name="from" value="{{ $from->format('Y-m-d') }}" class="border p-2">
        </label>
        <label>To
            <input type="date" name="to" value="{{ $to->format('Y-m-d') }}" class="border p-2">
        </label>
        <button class="bg-blue-700 text-white rounded p-2">Apply dates</button>
    </form>

    <p class="text-sm text-slate-600">
        Distance and fuel totals for the selected period. Distance comes from fuel-log odometer readings, or completed trips for months without them. N/A means insufficient data.
    </p>

    <x-data-table :headers="['Vehicle', 'Distance (km)', 'Fuel (litres)', 'Fuel cost (BDT)', 'km/L']">
        @forelse($vehicleEfficiency as $row)
            <tr class="text-sm">
                <td class="px-4 py-3">{{ $row['vehicle']->plate_number }}</td>
                <td class="px-4 py-3">{{ number_format($row['total_km'], 1) }}</td>
                <td class="px-4 py-3">{{ number_format($row['total_litres'], 2) }}</td>
                <td class="px-4 py-3">{{ number_format($row['total_fuel_cost'], 2) }}</td>
                <td class="px-4 py-3">{{ $row['km_per_litre'] !== null ? number_format($row['km_per_litre'], 2) : 'N/A' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="px-4 py-6 text-center">No vehicle data available.</td>
            </tr>
        @endforelse
    </x-data-table>
</div>
@endsection