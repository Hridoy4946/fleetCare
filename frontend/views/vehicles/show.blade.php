@extends('layouts.app')

@section('title', $vehicle->plate_number)
@section('page-title', 'Vehicle Details: ' . $vehicle->plate_number)

@section('content')
<div class="space-y-6">
    <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-bold font-mono">{{ $vehicle->plate_number }}</h2>
                <p class="text-sm text-slate-500">{{ $vehicle->make }} {{ $vehicle->model }} &middot; {{ $vehicle->year }} &middot; {{ $vehicle->department }}</p>
            </div>
            <x-status-badge :value="$vehicle->lifecycle_state" />
        </div>

        <div class="mt-6 grid grid-cols-3 gap-4 border-t pt-4 text-sm">
            <div>
                <span class="text-slate-400 block text-xs">Odometer</span>
                <span class="font-bold text-slate-800">{{ number_format($vehicle->odometer_km, 0) }} km</span>
            </div>
            <div>
                <span class="text-slate-400 block text-xs">Engine Number</span>
                <span class="font-mono text-slate-800">{{ $vehicle->engine_number }}</span>
            </div>
            <div>
                <span class="text-slate-400 block text-xs">Chassis Number</span>
                <span class="font-mono text-slate-800">{{ $vehicle->chassis_number }}</span>
            </div>
        </div>
    </div>
</div>
@endsection

