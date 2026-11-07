@extends('layouts.app')

@section('title', 'Edit ' . $vehicle->plate_number)
@section('page-title', 'Edit Vehicle: ' . $vehicle->plate_number)

@section('content')
<div class="max-w-2xl bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
    <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" class="space-y-4">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Plate Number *</label>
                <input type="text" name="plate_number" value="{{ old('plate_number', $vehicle->plate_number) }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Make *</label>
                <input type="text" name="make" value="{{ old('make', $vehicle->make) }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Model *</label>
                <input type="text" name="model" value="{{ old('model', $vehicle->model) }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Year *</label>
                <input type="number" name="year" value="{{ old('year', $vehicle->year) }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Lifecycle State *</label>
                <select name="lifecycle_state" class="w-full border rounded-lg px-3 py-2 text-sm">
                    @foreach($lifecycleStates as $ls)
                    <option value="{{ $ls }}" {{ $vehicle->lifecycle_state === $ls ? 'selected' : '' }}>{{ $ls }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Odometer (km) *</label>
                <input type="number" name="odometer_km" value="{{ old('odometer_km', $vehicle->odometer_km) }}" step="0.1" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
        </div>
        <div class="pt-4 flex gap-3">
            <button type="submit" class="px-5 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold">Update Vehicle</button>
            <a href="{{ route('vehicles.show', $vehicle) }}" class="px-4 py-2 text-sm text-slate-600">Cancel</a>
        </div>
    </form>
</div>
@endsection

