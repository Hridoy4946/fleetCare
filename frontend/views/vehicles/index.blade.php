@extends('layouts.app')

@section('title', 'Vehicle Registry')
@section('page-title', 'Fleet Vehicle Registry & Lifecycle Management')

@section('content')
<div class="space-y-6">

    {{-- Top KPI Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <a href="{{ route('vehicles.index') }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-slate-200 hover:ring-fleet-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Fleet</span>
            <p class="text-3xl font-bold text-slate-900 mt-1">{{ $stats['total'] }}</p>
            <p class="text-xs text-slate-400 mt-1">Registered vehicles</p>
        </a>
        <a href="{{ route('vehicles.index', ['lifecycle_state' => 'Active']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-emerald-200 hover:ring-emerald-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-emerald-600">Active</span>
            <p class="text-3xl font-bold text-emerald-700 mt-1">{{ $stats['active'] }}</p>
            <p class="text-xs text-emerald-600 mt-1">Available for dispatch</p>
        </a>
        <a href="{{ route('vehicles.index', ['lifecycle_state' => 'In Maintenance']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-amber-200 hover:ring-amber-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-amber-600">In Maintenance</span>
            <p class="text-3xl font-bold text-amber-700 mt-1">{{ $stats['in_maintenance'] }}</p>
            <p class="text-xs text-amber-600 mt-1">Service & repairs</p>
        </a>
        <a href="{{ route('vehicles.index', ['lifecycle_state' => 'Retired']) }}" class="p-4 bg-white rounded-xl shadow-sm ring-1 ring-slate-200 hover:ring-slate-400 transition block">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Retired</span>
            <p class="text-3xl font-bold text-slate-600 mt-1">{{ $stats['retired'] }}</p>
            <p class="text-xs text-slate-400 mt-1">Decommissioned</p>
        </a>
    </div>

    {{-- Search and Filter Controls --}}
    <div class="bg-white p-4 rounded-xl shadow-sm ring-1 ring-slate-200">
        <form method="GET" action="{{ route('vehicles.index') }}" class="flex flex-col md:flex-row gap-3 items-center justify-between">
            <div class="flex flex-wrap gap-2 items-center w-full md:w-auto">
                <div class="relative flex-1 md:w-64">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="Search plate, engine, make..."
                           class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>

                <select name="lifecycle_state" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                    <option value="">All Lifecycle States</option>
                    @foreach(\App\Models\Vehicle::LIFECYCLE_STATES as $state)
                    <option value="{{ $state }}" {{ request('lifecycle_state') === $state ? 'selected' : '' }}>{{ $state }}</option>
                    @endforeach
                </select>

                <select name="department" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                    <option value="">All Departments</option>
                    @foreach($departments as $dept)
                    <option value="{{ $dept }}" {{ request('department') === $dept ? 'selected' : '' }}>{{ $dept }}</option>
                    @endforeach
                </select>

                <button type="submit" class="px-4 py-2 bg-slate-800 text-white rounded-lg text-sm font-medium hover:bg-slate-900 transition">
                    Filter
                </button>
                @if(request()->anyFilled(['search', 'lifecycle_state', 'department', 'vehicle_type']))
                <a href="{{ route('vehicles.index') }}" class="text-xs text-slate-500 hover:text-slate-800">Clear</a>
                @endif
            </div>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
            <a href="{{ route('vehicles.create') }}" class="w-full md:w-auto flex items-center justify-center gap-2 px-4 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold hover:bg-fleet-700 transition shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Register New Vehicle
            </a>
            @endif
        </form>
    </div>

    {{-- Vehicles Table --}}
    <x-data-table :headers="['Plate Number', 'Vehicle Info', 'Department', 'Lifecycle State', 'Odometer', 'Dispatch Eligibility', 'Actions']">
        @forelse($vehicles as $vehicle)
        @php($isOverdue = in_array((string) $vehicle->getKey(), $overdueIds ?? [], true))
        <tr class="hover:bg-slate-50 text-sm transition {{ $isOverdue ? 'bg-amber-50' : '' }}">
            <td class="px-4 py-3 font-mono font-bold text-slate-800">
                <a href="{{ route('vehicles.show', $vehicle) }}" class="text-fleet-700 hover:underline">
                    {{ $vehicle->plate_number }}
                </a>
                <span class="block text-xs font-normal text-slate-400 font-sans">Eng: {{ $vehicle->engine_number }}</span>
            </td>
            <td class="px-4 py-3">
                <span class="font-medium text-slate-800">{{ $vehicle->make }} {{ $vehicle->model }}</span>
                <span class="block text-xs text-slate-500">{{ $vehicle->year }} &middot; {{ $vehicle->vehicle_type ?? 'Standard' }} &middot; {{ $vehicle->fuel_type }}</span>
            </td>
            <td class="px-4 py-3 text-slate-700">{{ $vehicle->department }}</td>
            <td class="px-4 py-3">
                @if($vehicle->lifecycle_state === \App\Models\Vehicle::LIFECYCLE_ACTIVE)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-emerald-500"></span> Active
                    </span>
                @elseif($vehicle->lifecycle_state === \App\Models\Vehicle::LIFECYCLE_IN_MAINTENANCE)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 border border-amber-200">
                        <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-amber-500"></span> In Maintenance
                    </span>
                @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-300">
                        <span class="w-1.5 h-1.5 mr-1.5 rounded-full bg-slate-400"></span> Retired
                    </span>
                @endif
            </td>
            <td class="px-4 py-3 tabular-nums font-medium text-slate-700">
                {{ number_format($vehicle->odometer_km, 0) }} km
                @if($isOverdue)
                    <span class="block text-[11px] font-semibold text-amber-700">Service overdue</span>
                @endif
            </td>
            <td class="px-4 py-3">
                @if(empty($blockers[(string) $vehicle->getKey()]))
                    <span class="inline-flex items-center text-xs font-medium text-emerald-700">
                        <svg class="w-4 h-4 mr-1 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Eligible
                    </span>
                @else
                    <span class="inline-flex items-center text-xs font-medium text-red-600" title="{{ implode(' ', $blockers[(string) $vehicle->getKey()]) }}">
                        <svg class="w-4 h-4 mr-1 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        Blocked{{ $vehicle->lifecycle_state !== 'Active' ? ' ('.$vehicle->lifecycle_state.')' : '' }}
                    </span>
                @endif
            </td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <a href="{{ route('vehicles.show', $vehicle) }}" class="px-2 py-1 text-xs font-medium text-fleet-700 hover:bg-fleet-50 rounded transition">Details</a>
                    @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true) && ! $vehicle->trashed())
                    <a href="{{ route('vehicles.edit', $vehicle) }}" class="px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded transition">Edit</a>
                    @endif
                </div>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-12 text-center text-slate-400">
                <svg class="w-12 h-12 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H4a2 2 0 01-2-2V6a2 2 0 012-2h12a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-5a2 2 0 00-2-2H10a2 2 0 00-2 2v5a2 2 0 002 2z"/></svg>
                No fleet vehicles found matching your criteria.
            </td>
        </tr>
        @endforelse
    </x-data-table>

    <div>{{ $vehicles->links() }}</div>

</div>
@endsection
