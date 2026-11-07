@extends('layouts.app')

@section('title', 'Add Vehicle')
@section('page-title', 'Add New Vehicle')

@section('content')
<div class="max-w-2xl bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200">
    <form method="POST" action="{{ route('vehicles.store') }}" class="space-y-4">
        @csrf
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Plate Number *</label>
                <input type="text" name="plate_number" value="{{ old('plate_number') }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Make *</label>
                <input type="text" name="make" value="{{ old('make') }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Model *</label>
                <input type="text" name="model" value="{{ old('model') }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Year *</label>
                <input type="number" name="year" value="{{ old('year', date('Y')) }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Engine Number *</label>
                <input type="text" name="engine_number" value="{{ old('engine_number') }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Chassis Number *</label>
                <input type="text" name="chassis_number" value="{{ old('chassis_number') }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Department *</label>
                <input type="text" name="department" value="{{ old('department') }}" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Fuel Type *</label>
                <select name="fuel_type" class="w-full border rounded-lg px-3 py-2 text-sm">
                    @foreach($fuelTypes as $ft)
                    <option value="{{ $ft }}">{{ $ft }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Lifecycle State *</label>
                <select name="lifecycle_state" class="w-full border rounded-lg px-3 py-2 text-sm">
                    @foreach($lifecycleStates as $ls)
                    <option value="{{ $ls }}">{{ $ls }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Odometer (km) *</label>
                <input type="number" name="odometer_km" value="{{ old('odometer_km', 0) }}" step="0.1" required class="w-full border rounded-lg px-3 py-2 text-sm" />
            </div>
        </div>
        <div class="pt-4 flex gap-3">
            <button type="submit" class="px-5 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold">Save Vehicle</button>
            <a href="{{ route('vehicles.index') }}" class="px-4 py-2 text-sm text-slate-600">Cancel</a>
        </div>
    </form>
</div>
@endsection

