@extends('layouts.app')

@section('title', 'Analytics Dashboard')
@section('page-title', 'Fleet Analytics Dashboard')

@section('content')
<div class="space-y-6">

    {{-- ---- KPI Cards ---- --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <x-stat-card label="Total Vehicles"       :value="$kpis['total_vehicles']"   color="blue" />
        <x-stat-card label="Active Vehicles"      :value="$kpis['active_vehicles']"  color="green" />
        <x-stat-card label="In Maintenance"       :value="$kpis['in_maintenance']"   color="amber" />
        <x-stat-card label="Active Drivers"       :value="$kpis['total_drivers']"    color="purple" />
        <x-stat-card label="Trips This Month"     :value="$kpis['trips_this_month']" color="blue" />
        <x-stat-card label="Completed Trips"      :value="$kpis['completed_trips']"  color="green" />
        <x-stat-card label="Open Work Orders"     :value="$kpis['open_work_orders']" color="amber" />
        <x-stat-card label="Pending Approvals"    :value="$kpis['pending_approvals']" color="red" />
    </div>

    {{-- ---- Alert Banners ---- --}}
    @if(array_sum($alerts) > 0)
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">

        @if($alerts['insurance_expiring'] > 0)
        <a href="{{ route('analytics.expiry-alerts') }}"
           class="flex items-center gap-3 p-4 rounded-lg bg-amber-50 ring-1 ring-amber-200 hover:ring-amber-400 transition">
            <span class="text-2xl font-bold text-amber-700">{{ $alerts['insurance_expiring'] }}</span>
            <span class="text-sm text-amber-700">{{ $alerts['insurance_expiring'] === 1 ? 'Vehicle' : 'Vehicles' }} with expiring insurance</span>
        </a>
        @endif

        @if($alerts['license_expiring'] > 0)
        <a href="{{ route('analytics.expiry-alerts') }}"
           class="flex items-center gap-3 p-4 rounded-lg bg-orange-50 ring-1 ring-orange-200 hover:ring-orange-400 transition">
            <span class="text-2xl font-bold text-orange-700">{{ $alerts['license_expiring'] }}</span>
            <span class="text-sm text-orange-700">{{ $alerts['license_expiring'] === 1 ? 'Driver' : 'Drivers' }} with expiring {{ $alerts['license_expiring'] === 1 ? 'license' : 'licenses' }}</span>
        </a>
        @endif

        @if($alerts['medical_expiring'] > 0)
        <a href="{{ route('analytics.expiry-alerts') }}"
           class="flex items-center gap-3 p-4 rounded-lg bg-purple-50 ring-1 ring-purple-200 hover:ring-purple-400 transition">
            <span class="text-2xl font-bold text-purple-700">{{ $alerts['medical_expiring'] }}</span>
            <span class="text-sm text-purple-700">{{ $alerts['medical_expiring'] === 1 ? 'Driver' : 'Drivers' }} with expiring medical clearance</span>
        </a>
        @endif

        @if($alerts['maintenance_overdue'] > 0)
        <a href="{{ route('maintenance-alerts.index') }}"
           class="flex items-center gap-3 p-4 rounded-lg bg-red-50 ring-1 ring-red-200 hover:ring-red-400 transition">
            <span class="text-2xl font-bold text-red-700">{{ $alerts['maintenance_overdue'] }}</span>
            <span class="text-sm text-red-700">{{ $alerts['maintenance_overdue'] === 1 ? 'Vehicle' : 'Vehicles' }} overdue for maintenance</span>
        </a>
        @endif

    </div>
    @endif

    {{-- ---- Quick Links ---- --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('analytics.cost-per-km') }}"
           class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5 hover:ring-fleet-400 transition group">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 group-hover:text-fleet-600 transition">Report</p>
            <p class="mt-1 text-lg font-bold text-slate-800">Cost per Kilometre</p>
            <p class="text-sm text-slate-500 mt-1">Fuel spend benchmarked against trip distances.</p>
        </a>
        <a href="{{ route('analytics.fuel-efficiency') }}"
           class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5 hover:ring-fleet-400 transition group">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 group-hover:text-fleet-600 transition">Report</p>
            <p class="mt-1 text-lg font-bold text-slate-800">Fuel Efficiency</p>
            <p class="text-sm text-slate-500 mt-1">km/L performance ranking across the fleet.</p>
        </a>
        <a href="{{ route('analytics.department-costs') }}"
           class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5 hover:ring-fleet-400 transition group">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 group-hover:text-fleet-600 transition">Report</p>
            <p class="mt-1 text-lg font-bold text-slate-800">Department Costs</p>
            <p class="text-sm text-slate-500 mt-1">Fuel + maintenance costs broken down by department.</p>
        </a>
    </div>

    {{-- ---- Recent Trips ---- --}}
    <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-semibold text-slate-800">Recent Trip Activity (Last 7 Days)</h3>
            @if(auth()->user()?->role !== 'maintenance_staff')
            <a href="{{ route('trips.index') }}" class="text-sm text-fleet-600 hover:underline">View all →</a>
            @endif
        </div>
        <x-data-table :headers="['Plate', 'Driver', 'Route', 'Scheduled', 'Status', 'Cost']">
            @forelse($recentTrips as $trip)
            <tr class="hover:bg-slate-50 transition text-sm">
                <td class="px-4 py-3 font-mono font-semibold text-slate-700">
                    {{ optional($trip->vehicle)->plate_number ?? '—' }}
                </td>
                <td class="px-4 py-3 text-slate-600">
                    {{ optional(optional($trip->driver)->user)->name ?? '—' }}
                </td>
                <td class="px-4 py-3 text-slate-600">
                    {{ $trip->route_details['origin'] ?? '?' }} → {{ $trip->route_details['destination'] ?? '?' }}
                </td>
                <td class="px-4 py-3 text-slate-500 tabular-nums">
                    {{ \Carbon\Carbon::parse($trip->scheduled_time)->format('d M, H:i') }}
                </td>
                <td class="px-4 py-3">
                    <x-status-badge :value="$trip->status" />
                </td>
                <td class="px-4 py-3 tabular-nums text-slate-700">
                    {{ $trip->totalCost() > 0 ? number_format($trip->totalCost(), 2) : '—' }}
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="px-4 py-8 text-center text-slate-400 text-sm">No trips in the last 7 days.</td>
            </tr>
            @endforelse
        </x-data-table>
    </div>

</div>
@endsection
