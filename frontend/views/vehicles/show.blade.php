@extends('layouts.app')

@section('title', $vehicle->plate_number)
@section('page-title', 'Vehicle Details: ' . $vehicle->plate_number)

@section('content')
<div class="space-y-6">

    {{-- Top Action Bar --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('vehicles.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-800 flex items-center gap-1">
            &larr; Back to Vehicle Registry
        </a>
        <div class="flex items-center gap-2">
            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
            <a href="{{ route('vehicles.edit', $vehicle) }}" class="px-3 py-1.5 text-xs font-semibold border border-slate-300 bg-white hover:bg-slate-50 rounded-lg text-slate-700 transition">
                Edit Specifications
            </a>
            @endif
            @if($vehicle->isDispatchable() && in_array(auth()->user()?->role, ['super_admin','fleet_manager','manager','admin'], true))
            <a href="{{ route('trips.dispatch') }}?vehicle_id={{ $vehicle->getKey() }}" class="px-3 py-1.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition shadow-sm">
                + Dispatch Trip
            </a>
            @endif
        </div>
    </div>

    {{-- Feature 11: maintenance threshold banner --}}
    @if(!empty($maintenanceDue))
    <div class="flex items-start gap-3 p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
        <span><strong>Maintenance Overdue:</strong> This vehicle has reached its scheduled service threshold ({{ implode(', ', $maintenanceMessages ?? []) }}). Please raise a work order.</span>
    </div>
    @elseif(!empty($approachingThreshold))
    <div class="flex items-start gap-3 p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
        <span><strong>Service Approaching:</strong> This vehicle is nearing its next service ({{ implode(', ', $maintenanceMessages ?? []) }}).</span>
    </div>
    @endif

    {{-- Hero Summary Card --}}
    <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-slate-100">
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-3xl font-extrabold font-mono text-slate-900 tracking-tight">{{ $vehicle->plate_number }}</h1>
                    @if($vehicle->lifecycle_state === \App\Models\Vehicle::LIFECYCLE_ACTIVE)
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                            <span class="w-2 h-2 mr-1.5 rounded-full bg-emerald-500"></span> Active
                        </span>
                    @elseif($vehicle->lifecycle_state === \App\Models\Vehicle::LIFECYCLE_IN_MAINTENANCE)
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300">
                            <span class="w-2 h-2 mr-1.5 rounded-full bg-amber-500"></span> In Maintenance
                        </span>
                    @else
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-slate-100 text-slate-700 border border-slate-300">
                            <span class="w-2 h-2 mr-1.5 rounded-full bg-slate-500"></span> Retired
                        </span>
                    @endif
                </div>
                <p class="text-sm text-slate-600 mt-1">
                    {{ $vehicle->make }} {{ $vehicle->model }} &middot; {{ $vehicle->year }} &middot; {{ $vehicle->vehicle_type ?? 'Fleet Asset' }} &middot; Department: <strong class="text-slate-800">{{ $vehicle->department }}</strong>
                </p>
            </div>

            {{-- Dispatch Eligibility Banner --}}
            <div class="p-3 rounded-lg {{ $vehicle->isDispatchable() ? 'bg-emerald-50 border border-emerald-200 text-emerald-800' : 'bg-red-50 border border-red-200 text-red-800' }} text-xs">
                <div class="flex items-center gap-2">
                    @if($vehicle->isDispatchable())
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <div>
                            <p class="font-bold">Dispatch Eligible</p>
                            <p class="text-[11px] text-emerald-700">Vehicle is Active and ready for journey scheduling.</p>
                        </div>
                    @else
                        <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <div>
                            <p class="font-bold">Dispatch Prohibited</p>
                            <p class="text-[11px] text-red-700">
                                @if($vehicle->lifecycle_state !== \App\Models\Vehicle::LIFECYCLE_ACTIVE)
                                    Cannot dispatch vehicle while status is <strong>{{ $vehicle->lifecycle_state }}</strong>.
                                @elseif($vehicle->isInsuranceExpired())
                                    Cannot dispatch vehicle: Insurance policy has expired.
                                @endif
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Specs Grid --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 pt-6 text-sm">
            <div class="bg-slate-50 p-3 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">Odometer Reading</span>
                <span class="text-xl font-bold font-mono text-slate-800">{{ number_format($vehicle->odometer_km, 0) }} km</span>
            </div>
            <div class="bg-slate-50 p-3 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">Engine Number</span>
                <span class="text-sm font-mono font-bold text-slate-800">{{ $vehicle->engine_number }}</span>
            </div>
            <div class="bg-slate-50 p-3 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">Chassis / VIN</span>
                <span class="text-sm font-mono font-bold text-slate-800">{{ $vehicle->chassis_number }}</span>
            </div>
            <div class="bg-slate-50 p-3 rounded-lg border border-slate-100">
                <span class="text-xs text-slate-500 uppercase font-semibold block">Fuel Specification</span>
                <span class="text-sm font-bold text-slate-800">{{ $vehicle->fuel_type }} ({{ $vehicle->fuel_capacity_l ?? '—' }} L)</span>
            </div>
        </div>
    </div>

    {{-- Main Columns: Lifecycle State Transition & History --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Left 1 Column: Change Lifecycle State Control --}}
        <div class="lg:col-span-1 bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <div>
                <h3 class="text-base font-bold text-slate-800">Lifecycle State Transition</h3>
                <p class="text-xs text-slate-500">Transition vehicle between operational, maintenance, or retired states with required justification</p>
            </div>

            @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
            <form method="POST" action="{{ route('vehicles.state', $vehicle) }}" class="space-y-4 pt-2">
                @csrf
                @method('PATCH')

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Target Lifecycle State *</label>
                    <select name="lifecycle_state" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach(\App\Models\Vehicle::LIFECYCLE_STATES as $state)
                        <option value="{{ $state }}" {{ $vehicle->lifecycle_state === $state ? 'selected' : '' }}>
                            {{ $state }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Reason for State Change *</label>
                    <textarea name="reason" rows="3" required placeholder="Provide clear justification (e.g. Scheduled 50,000 km overhaul, Engine repair, Decommissioned)..."
                              class="w-full border border-slate-300 rounded-lg p-2.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"></textarea>
                    <p class="text-[11px] text-slate-400 mt-0.5">This reason is permanently appended to the vehicle's lifecycle audit history.</p>
                </div>

                <button type="submit" class="w-full py-2.5 bg-slate-800 hover:bg-slate-900 text-white rounded-lg text-sm font-bold transition shadow-sm">
                    Apply State Transition
                </button>
            </form>
            @else
            <p class="text-xs text-slate-500 bg-slate-50 border border-slate-200 rounded-lg p-3">
                Read-only access — lifecycle state transitions are restricted to operational staff.
            </p>
            @endif

            <div class="border-t border-slate-100 pt-3">
                <span class="text-xs text-slate-400">Current Status Notes:</span>
                <p class="text-xs font-medium text-slate-600 mt-0.5 italic">
                    {{ $vehicle->status_notes ?: 'No specific notes recorded.' }}
                </p>
            </div>
        </div>

        {{-- Right 2 Columns: Lifecycle Audit History Timeline --}}
        <div class="lg:col-span-2 bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
            <h3 class="text-base font-bold text-slate-800 mb-1">Lifecycle Transition History</h3>
            <p class="text-xs text-slate-500 mb-5">Permanent audit record of all lifecycle changes for compliance validation</p>

            @php $history = array_reverse($vehicle->lifecycle_history ?? []); @endphp

            @if(count($history) > 0)
            <div class="relative border-l-2 border-slate-200 ml-3 space-y-6">
                @foreach($history as $entry)
                <div class="relative pl-6">
                    {{-- Dot --}}
                    <div class="absolute -left-2 top-1 w-4 h-4 rounded-full border-2 border-white
                        {{ ($entry['to_state'] ?? '') === 'Active' ? 'bg-emerald-500' : (($entry['to_state'] ?? '') === 'In Maintenance' ? 'bg-amber-500' : 'bg-slate-500') }}">
                    </div>

                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wider
                            {{ ($entry['to_state'] ?? '') === 'Active' ? 'text-emerald-700' : (($entry['to_state'] ?? '') === 'In Maintenance' ? 'text-amber-700' : 'text-slate-700') }}">
                            {{ $entry['from_state'] ?? 'Start' }} &rarr; {{ $entry['to_state'] ?? 'State' }}
                        </span>
                        <span class="text-[11px] text-slate-400">
                            {{ isset($entry['timestamp']) ? \Carbon\Carbon::parse($entry['timestamp'])->format('d M Y, h:i A') : '—' }}
                        </span>
                    </div>

                    <p class="text-sm font-medium text-slate-800 mt-1">
                        "{{ $entry['reason'] ?? 'No reason provided' }}"
                    </p>

                    <p class="text-xs text-slate-400 mt-0.5">
                        Initiated by: <span class="font-semibold text-slate-600">{{ $entry['changed_by_name'] ?? 'System' }}</span>
                    </p>
                </div>
                @endforeach
            </div>
            @else
            <p class="text-xs text-slate-400 py-6 text-center">No lifecycle state transitions recorded yet.</p>
            @endif
        </div>

    </div>

    {{-- Bottom Row: Recent Trips & Work Orders --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div class="bg-white p-5 rounded-xl shadow-sm ring-1 ring-slate-200">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-3">Recent Trips Assigned</h4>
            @forelse($recentTrips as $trip)
            <div class="py-2.5 border-b border-slate-100 last:border-0 flex items-center justify-between text-xs">
                <div>
                    <span class="font-bold text-slate-800">{{ $trip->route_details['origin'] ?? 'Origin' }} &rarr; {{ $trip->route_details['destination'] ?? 'Destination' }}</span>
                    <span class="block text-slate-400">{{ \Carbon\Carbon::parse($trip->scheduled_time)->format('d M Y') }}</span>
                </div>
                <x-status-badge :value="$trip->status" />
            </div>
            @empty
            <p class="text-xs text-slate-400 py-4 text-center">No trips logged yet for this vehicle.</p>
            @endforelse
        </div>

        <div class="bg-white p-5 rounded-xl shadow-sm ring-1 ring-slate-200">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-3">Active Work Orders</h4>
            @forelse($openWorkOrders as $wo)
            <div class="py-2.5 border-b border-slate-100 last:border-0 flex items-center justify-between text-xs">
                <div>
                    <span class="font-bold text-slate-800">{{ $wo->scope }} - {{ Str::limit($wo->description, 35) }}</span>
                    <span class="block text-slate-400">Scheduled: {{ $wo->scheduled_date ? \Carbon\Carbon::parse($wo->scheduled_date)->format('d M Y') : 'Pending' }}</span>
                </div>
                <x-status-badge :value="$wo->status" />
            </div>
            @empty
            <p class="text-xs text-slate-400 py-4 text-center">No open work orders.</p>
            @endforelse
        </div>
    </div>

</div>
@endsection
