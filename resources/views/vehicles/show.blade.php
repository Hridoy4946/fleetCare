@extends('layouts.app')

@section('title', $vehicle->plate_number)
@section('page-title', 'Vehicle: ' . $vehicle->plate_number)

@section('content')
<div class="space-y-5">

    {{-- ---- Maintenance Alerts ---- --}}
    @if($maintenanceDue)
    <div class="flex items-center gap-3 px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
        <svg class="w-5 h-5 flex-shrink-0 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span><strong>Maintenance Overdue:</strong> This vehicle has exceeded its scheduled service interval. Please create a work order.</span>
        <a href="{{ route('maintenance.create') }}?vehicle_id={{ $vehicle->getKey() }}"
           class="ml-auto text-xs font-semibold text-red-700 hover:text-red-900 underline">Create Work Order →</a>
    </div>
    @elseif($approachingThreshold)
    <div class="flex items-center gap-3 px-4 py-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm">
        <svg class="w-5 h-5 flex-shrink-0 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span><strong>Service Approaching:</strong> This vehicle is nearing its next service interval at {{ number_format($vehicle->next_service_km) }} km.</span>
    </div>
    @endif

    {{-- ---- Hero Card ---- --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
        <div class="flex items-start justify-between flex-wrap gap-4">
            <div>
                <div class="flex items-center gap-3 flex-wrap">
                    <h2 class="text-2xl font-bold text-slate-900 font-mono">{{ $vehicle->plate_number }}</h2>
                    <x-status-badge :value="$vehicle->lifecycle_state" />
                    @if($vehicle->isInsuranceExpired())
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                        Insurance Expired
                    </span>
                    @endif
                </div>
                <p class="mt-1 text-slate-500 text-sm">
                    {{ $vehicle->make }} {{ $vehicle->model }} &middot; {{ $vehicle->year }} &middot; {{ $vehicle->fuel_type }}
                </p>
                <p class="text-slate-500 text-sm">{{ $vehicle->department }}</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('vehicles.edit', $vehicle) }}"
                   class="px-4 py-2 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
                    Edit Vehicle
                </a>
                <a href="{{ route('trips.dispatch') }}?vehicle_id={{ $vehicle->getKey() }}"
                   class="px-4 py-2 text-sm font-medium bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition">
                    Dispatch Trip
                </a>
            </div>
        </div>

        {{-- KPI Row --}}
        <div class="mt-6 grid grid-cols-2 sm:grid-cols-4 gap-4 border-t border-slate-100 pt-5">
            <div class="text-center">
                <p class="text-2xl font-bold text-slate-800 tabular-nums">{{ number_format($vehicle->odometer_km, 0) }}</p>
                <p class="text-xs text-slate-500 mt-0.5">Odometer (km)</p>
            </div>
            <div class="text-center">
                <p class="text-2xl font-bold text-slate-800 tabular-nums">{{ number_format($vehicle->next_service_km ?? 0, 0) }}</p>
                <p class="text-xs text-slate-500 mt-0.5">Next Service (km)</p>
            </div>
            <div class="text-center">
                <p class="text-2xl font-bold {{ $vehicle->isInsuranceExpired() ? 'text-red-600' : 'text-slate-800' }} tabular-nums">
                    {{ $vehicle->insurance_expiry ? \Carbon\Carbon::parse($vehicle->insurance_expiry)->format('d M Y') : '—' }}
                </p>
                <p class="text-xs text-slate-500 mt-0.5">Insurance Expiry</p>
            </div>
            <div class="text-center">
                <p class="text-2xl font-bold text-slate-800 tabular-nums">{{ $openWorkOrders->count() }}</p>
                <p class="text-xs text-slate-500 mt-0.5">Open Work Orders</p>
            </div>
        </div>
    </div>

    {{-- ---- Vehicle Details ---- --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

        <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5">
            <h3 class="text-sm font-semibold text-slate-700 mb-3 uppercase tracking-wide">Identity & Registration</h3>
            <dl class="space-y-2 text-sm">
                @foreach([
                    'Engine Number'  => $vehicle->engine_number,
                    'Chassis Number' => $vehicle->chassis_number,
                    'Fuel Type'      => $vehicle->fuel_type,
                    'Fuel Capacity'  => $vehicle->fuel_capacity_l ? number_format($vehicle->fuel_capacity_l, 1).' L' : '—',
                    'Registration Expiry' => $vehicle->registration_expiry ? \Carbon\Carbon::parse($vehicle->registration_expiry)->format('d M Y') : '—',
                    'Telematics Device'   => $vehicle->telematics_device_id ?? '—',
                ] as $key => $val)
                <div class="flex items-baseline justify-between gap-2">
                    <dt class="text-slate-500 flex-shrink-0">{{ $key }}</dt>
                    <dd class="font-medium text-slate-800 text-right font-mono">{{ $val }}</dd>
                </div>
                @endforeach
            </dl>
        </div>

        {{-- Recent Trips --}}
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-sm font-semibold text-slate-700 uppercase tracking-wide">Recent Trips</h3>
                <a href="{{ route('trips.index') }}?vehicle_id={{ $vehicle->getKey() }}"
                   class="text-xs text-fleet-600 hover:underline">View all →</a>
            </div>
            @forelse($recentTrips as $trip)
            <div class="flex items-center justify-between py-2 border-b border-slate-100 last:border-0 text-sm">
                <div>
                    <p class="font-medium text-slate-800">
                        {{ $trip->route_details['origin'] ?? '?' }} → {{ $trip->route_details['destination'] ?? '?' }}
                    </p>
                    <p class="text-xs text-slate-400">{{ \Carbon\Carbon::parse($trip->scheduled_time)->format('d M Y, H:i') }}</p>
                </div>
                <x-status-badge :value="$trip->status" />
            </div>
            @empty
            <p class="text-xs text-slate-400 mt-2">No trips recorded yet.</p>
            @endforelse
        </div>

    </div>

    {{-- Notes --}}
    @if($vehicle->notes)
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5">
        <h3 class="text-sm font-semibold text-slate-700 mb-2">Notes</h3>
        <p class="text-sm text-slate-600">{{ $vehicle->notes }}</p>
    </div>
    @endif

</div>
@endsection

