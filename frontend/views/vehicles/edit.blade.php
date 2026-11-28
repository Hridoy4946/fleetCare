@extends('layouts.app')

@section('title', 'Edit ' . $vehicle->plate_number)
@section('page-title', 'Edit Vehicle Specifications: ' . $vehicle->plate_number)

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-bold text-slate-800">Edit Specifications</h2>
            <p class="text-xs text-slate-500">Update registration information and parameters for vehicle {{ $vehicle->plate_number }}</p>
        </div>
        <a href="{{ route('vehicles.show', $vehicle) }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">&larr; Back to Details</a>
    </div>

    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm">
        <p class="font-semibold mb-1">Please fix the following validation errors:</p>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- Section 1: Identification --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                1. Official Registration & Serial Identification
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Plate Number *</label>
                    <input type="text" name="plate_number" value="{{ old('plate_number', $vehicle->plate_number) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm uppercase font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Engine Number *</label>
                    <input type="text" name="engine_number" value="{{ old('engine_number', $vehicle->engine_number) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Chassis / VIN Number *</label>
                    <input type="text" name="chassis_number" value="{{ old('chassis_number', $vehicle->chassis_number) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
        </div>

        {{-- Section 2: Specifications --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                2. Vehicle Specifications
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Make / Manufacturer *</label>
                    <input type="text" name="make" value="{{ old('make', $vehicle->make) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Model *</label>
                    <input type="text" name="model" value="{{ old('model', $vehicle->model) }}" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Year *</label>
                    <input type="number" name="year" value="{{ old('year', $vehicle->year) }}" required min="1980" max="{{ date('Y') + 1 }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Vehicle Classification Type *</label>
                    <select name="vehicle_type" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($vehicleTypes as $vt)
                        <option value="{{ $vt }}" {{ old('vehicle_type', $vehicle->vehicle_type) === $vt ? 'selected' : '' }}>{{ $vt }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Primary Fuel Type *</label>
                    <select name="fuel_type" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($fuelTypes as $ft)
                        <option value="{{ $ft }}" {{ old('fuel_type', $vehicle->fuel_type) === $ft ? 'selected' : '' }}>{{ $ft }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Fuel Tank Capacity (L)</label>
                    <input type="number" name="fuel_capacity_l" value="{{ old('fuel_capacity_l', $vehicle->fuel_capacity_l) }}" step="0.1" min="0"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
        </div>

        {{-- Section 3: Operations & Department --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                3. Department Assignment & Odometer
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Assigned Department *</label>
                    <select name="department" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($departments as $dept)
                        <option value="{{ $dept }}" {{ old('department', $vehicle->department) === $dept ? 'selected' : '' }}>{{ $dept }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Current Odometer (km) *</label>
                    <input type="number" name="odometer_km" value="{{ old('odometer_km', $vehicle->odometer_km) }}" step="0.1" min="0" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Next Service Target (km)</label>
                    <input type="number" name="next_service_km" value="{{ old('next_service_km', $vehicle->next_service_km) }}" step="100" min="0"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Acquisition Date</label>
                    <input type="date" name="acquisition_date" value="{{ old('acquisition_date', optional($vehicle->acquisition_date)->format('Y-m-d')) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Insurance Expiry Date</label>
                    <input type="date" name="insurance_expiry" value="{{ old('insurance_expiry', optional($vehicle->insurance_expiry)->format('Y-m-d')) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Registration Expiry Date</label>
                    <input type="date" name="registration_expiry" value="{{ old('registration_expiry', optional($vehicle->registration_expiry)->format('Y-m-d')) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Operational Notes</label>
                <textarea name="notes" rows="2" class="w-full border border-slate-300 rounded-lg p-3 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">{{ old('notes', $vehicle->notes) }}</textarea>
            </div>
        </div>

        @include('vehicles.partials.service-schedule')

        <div class="flex items-center justify-between pt-2">
            {{-- Separate delete / retire form trigger --}}
            <button type="button" onclick="if(confirm('Are you sure you want to retire this vehicle?')){ document.getElementById('delete-vehicle-form').submit(); }"
                    class="px-4 py-2 text-xs font-semibold text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition">
                Retire Vehicle
            </button>

            <div class="flex items-center gap-3">
                <a href="{{ route('vehicles.show', $vehicle) }}" class="px-5 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-800">Cancel</a>
                <button type="submit" class="px-6 py-2.5 bg-fleet-600 hover:bg-fleet-700 text-white text-sm font-bold rounded-lg shadow-sm transition">
                    Save Changes
                </button>
            </div>
        </div>
    </form>

    <form id="delete-vehicle-form" method="POST" action="{{ route('vehicles.destroy', $vehicle) }}" class="hidden">
        @csrf
        @method('DELETE')
    </form>

</div>
@endsection
