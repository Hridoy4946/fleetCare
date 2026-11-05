@extends('layouts.app')

@section('title', 'Vehicles')
@section('page-title', 'Vehicle Registry')

@section('content')
<div class="space-y-5">

    {{-- Page actions --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <form method="GET" action="{{ route('vehicles.index') }}"
              class="flex flex-wrap items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}"
                   placeholder="Search plate, make, department…"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none w-56" />

            <select name="lifecycle_state"
                    class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                <option value="">All States</option>
                @foreach(\App\Models\Vehicle::LIFECYCLE_STATES as $state)
                    <option value="{{ $state }}" {{ request('lifecycle_state') === $state ? 'selected' : '' }}>
                        {{ $state }}
                    </option>
                @endforeach
            </select>

            <button type="submit"
                    class="px-4 py-1.5 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
                Filter
            </button>
            <a href="{{ route('vehicles.index') }}"
               class="text-sm text-slate-500 hover:text-slate-700">Reset</a>
        </form>

        <a href="{{ route('vehicles.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition shadow-sm">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Add Vehicle
        </a>
    </div>

    {{-- Table --}}
    <x-data-table :headers="['Plate Number', 'Make / Model', 'Department', 'Lifecycle State', 'Odometer (km)', 'Insurance Expiry', 'Actions']">
        @forelse($vehicles as $vehicle)
        <tr class="hover:bg-slate-50 transition {{ in_array((string)$vehicle->getKey(), $overdueIds) ? 'bg-amber-50' : '' }}">
            <td class="px-4 py-3 font-mono font-semibold text-slate-800">
                <a href="{{ route('vehicles.show', $vehicle) }}" class="hover:text-fleet-700 hover:underline">
                    {{ $vehicle->plate_number }}
                </a>
                @if(in_array((string)$vehicle->getKey(), $overdueIds))
                <span class="ml-2 inline-flex items-center px-1.5 py-0.5 rounded text-xs bg-amber-100 text-amber-700 font-semibold">
                    ⚠ Service Due
                </span>
                @endif
            </td>
            <td class="px-4 py-3 text-slate-700">{{ $vehicle->make }} {{ $vehicle->model }} ({{ $vehicle->year }})</td>
            <td class="px-4 py-3 text-slate-600">{{ $vehicle->department }}</td>
            <td class="px-4 py-3">
                <x-status-badge :value="$vehicle->lifecycle_state" />
            </td>
            <td class="px-4 py-3 text-slate-700 tabular-nums">
                {{ number_format($vehicle->odometer_km, 0) }}
            </td>
            <td class="px-4 py-3 text-slate-600 tabular-nums">
                @if($vehicle->insurance_expiry)
                    <span class="{{ $vehicle->isInsuranceExpired() ? 'text-red-600 font-semibold' : '' }}">
                        {{ \Carbon\Carbon::parse($vehicle->insurance_expiry)->format('d M Y') }}
                    </span>
                @else
                    <span class="text-slate-400">—</span>
                @endif
            </td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <a href="{{ route('vehicles.show', $vehicle) }}"
                       class="text-xs text-fleet-600 hover:text-fleet-800 font-medium">View</a>
                    <a href="{{ route('vehicles.edit', $vehicle) }}"
                       class="text-xs text-slate-500 hover:text-slate-700 font-medium">Edit</a>
                    <form method="POST" action="{{ route('vehicles.destroy', $vehicle) }}"
                          onsubmit="return confirm('Retire this vehicle?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-xs text-red-500 hover:text-red-700 font-medium">Retire</button>
                    </form>
                </div>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-sm">
                No vehicles found. <a href="{{ route('vehicles.create') }}" class="text-fleet-600 hover:underline">Add the first vehicle.</a>
            </td>
        </tr>
        @endforelse
    </x-data-table>

    {{-- Pagination --}}
    <div>{{ $vehicles->links() }}</div>

</div>
@endsection

