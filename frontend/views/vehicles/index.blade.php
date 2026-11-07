@extends('layouts.app')

@section('title', 'Vehicles')
@section('page-title', 'Vehicle Registry')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <form method="GET" action="{{ route('vehicles.index') }}" class="flex items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search plate, make…"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm w-56" />
            <button type="submit" class="px-4 py-1.5 text-sm bg-fleet-600 text-white rounded-lg">Filter</button>
        </form>
        <a href="{{ route('vehicles.create') }}" class="px-4 py-2 text-sm bg-fleet-600 text-white rounded-lg">+ Add Vehicle</a>
    </div>

    <x-data-table :headers="['Plate Number', 'Make / Model', 'Department', 'Status', 'Odometer (km)', 'Actions']">
        @forelse($vehicles as $vehicle)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 font-mono font-semibold">
                <a href="{{ route('vehicles.show', $vehicle) }}" class="text-fleet-700 hover:underline">
                    {{ $vehicle->plate_number }}
                </a>
            </td>
            <td class="px-4 py-3">{{ $vehicle->make }} {{ $vehicle->model }} ({{ $vehicle->year }})</td>
            <td class="px-4 py-3">{{ $vehicle->department }}</td>
            <td class="px-4 py-3"><x-status-badge :value="$vehicle->lifecycle_state" /></td>
            <td class="px-4 py-3">{{ number_format($vehicle->odometer_km, 0) }} km</td>
            <td class="px-4 py-3 flex gap-2">
                <a href="{{ route('vehicles.show', $vehicle) }}" class="text-xs text-fleet-600 hover:underline">View</a>
                <a href="{{ route('vehicles.edit', $vehicle) }}" class="text-xs text-slate-500 hover:underline">Edit</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="px-4 py-8 text-center text-slate-400">No vehicles registered yet.</td>
        </tr>
        @endforelse
    </x-data-table>

    <div>{{ $vehicles->links() }}</div>
</div>
@endsection

