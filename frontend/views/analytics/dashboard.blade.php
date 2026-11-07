@extends('layouts.app')

@section('title', 'Analytics')
@section('page-title', 'Fleet Telematics & Analytics Dashboard')

@section('content')
<div class="space-y-6">
    <div class="grid grid-cols-4 gap-4">
        <x-stat-card label="Total Vehicles" :value="$kpis['total_vehicles']" color="blue" />
        <x-stat-card label="Active Fleet" :value="$kpis['active_vehicles']" color="green" />
        <x-stat-card label="In Maintenance" :value="$kpis['in_maintenance']" color="amber" />
        <x-stat-card label="Active Drivers" :value="$kpis['total_drivers']" color="purple" />
    </div>

    <div class="grid grid-cols-2 gap-4">
        <a href="{{ route('analytics.cost-per-km') }}" class="p-5 bg-white rounded-xl shadow-sm ring-1 ring-slate-200 hover:ring-fleet-500 transition block">
            <h3 class="font-bold text-slate-800 text-lg">Cost per Kilometer Report &rarr;</h3>
            <p class="text-xs text-slate-500 mt-1">Review operational and fuel expense efficiency metrics per vehicle.</p>
        </a>
        <a href="{{ route('analytics.expiry-alerts') }}" class="p-5 bg-white rounded-xl shadow-sm ring-1 ring-slate-200 hover:ring-fleet-500 transition block">
            <h3 class="font-bold text-slate-800 text-lg">Compliance & Expiry Alerts &rarr;</h3>
            <p class="text-xs text-slate-500 mt-1">Monitor upcoming insurance, road tax, and driver license expiration deadlines.</p>
        </a>
    </div>
</div>
@endsection

