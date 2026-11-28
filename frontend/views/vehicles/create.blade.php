@extends('layouts.app')

@section('title', 'Register Fleet Vehicle')
@section('page-title', 'Feature 1: Fleet Vehicle Registration')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-lg font-bold text-slate-800">New Vehicle Registration</h2>
            <p class="text-xs text-slate-500">Add an asset to the centralized fleet registry with lifecycle tracking</p>
        </div>
        <a href="{{ route('vehicles.index') }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">&larr; Back to Registry</a>
    </div>

    @if($errors->any())
    <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm">
        <p class="font-semibold mb-1">Please correct the following errors:</p>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <form method="POST" action="{{ route('vehicles.store') }}" class="space-y-6">
        @csrf

        {{-- Section 1: Identification --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                1. Official Registration & Serial Identification
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">License Plate Number *</label>
                    <input type="text" name="plate_number" value="{{ old('plate_number') }}" required placeholder="e.g. DHA-GA-11-2233"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm uppercase font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none @error('plate_number') border-red-400 @enderror" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Engine Number *</label>
                    <input type="text" name="engine_number" value="{{ old('engine_number') }}" required placeholder="e.g. 1NZ-FE-482910"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Chassis / VIN Number *</label>
                    <input type="text" name="chassis_number" value="{{ old('chassis_number') }}" required placeholder="e.g. JT711K00928172"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
        </div>

        {{-- Section 2: Specifications --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                2. Vehicle Specifications & Capacity
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Make / Manufacturer *</label>
                    <input type="text" name="make" value="{{ old('make') }}" required placeholder="e.g. Toyota"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Model *</label>
                    <input type="text" name="model" value="{{ old('model') }}" required placeholder="e.g. HiAce Commuter"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Manufacturing Year *</label>
                    <input type="number" name="year" value="{{ old('year', date('Y')) }}" required min="1980" max="{{ date('Y') + 1 }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Vehicle Classification Type *</label>
                    <select name="vehicle_type" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($vehicleTypes as $vt)
                        <option value="{{ $vt }}" {{ old('vehicle_type') === $vt ? 'selected' : '' }}>{{ $vt }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Primary Fuel Type *</label>
                    <select name="fuel_type" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($fuelTypes as $ft)
                        <option value="{{ $ft }}" {{ old('fuel_type') === $ft ? 'selected' : '' }}>{{ $ft }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Fuel Tank Capacity (L)</label>
                    <input type="number" name="fuel_capacity_l" value="{{ old('fuel_capacity_l') }}" step="0.1" min="0" placeholder="e.g. 65"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>
        </div>

        {{-- Section 3: Operations & Lifecycle --}}
        <div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
                3. Department Assignment & Lifecycle State
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Assigned Department *</label>
                    <select name="department" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($departments as $dept)
                        <option value="{{ $dept }}" {{ old('department') === $dept ? 'selected' : '' }}>{{ $dept }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Initial Lifecycle State *</label>
                    <select name="lifecycle_state" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                        @foreach($lifecycleStates as $ls)
                        <option value="{{ $ls }}" {{ old('lifecycle_state', 'Active') === $ls ? 'selected' : '' }}>
                            {{ $ls }} {{ $ls === 'Active' ? '(Ready for Dispatch)' : '' }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Initial Odometer Reading (km) *</label>
                    <input type="number" name="odometer_km" value="{{ old('odometer_km', 0) }}" step="0.1" min="0" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Acquisition Date</label>
                    <input type="date" name="acquisition_date" value="{{ old('acquisition_date', date('Y-m-d')) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Next Service Threshold (km)</label>
                    <input type="number" name="next_service_km" value="{{ old('next_service_km', 10000) }}" step="100" min="0"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Insurance Policy Expiry Date</label>
                    <input type="date" name="insurance_expiry" value="{{ old('insurance_expiry') }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Operational Notes</label>
                <textarea name="notes" rows="2" placeholder="Optional comments regarding vehicle acquisition, condition, or assignments..."
                          class="w-full border border-slate-300 rounded-lg p-3 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">{{ old('notes') }}</textarea>
            </div>
        </div>

        @include('vehicles.partials.service-schedule')

        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="{{ route('vehicles.index') }}" class="px-5 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-800">Cancel</a>
            <button type="submit" class="px-6 py-2.5 bg-fleet-600 hover:bg-fleet-700 text-white text-sm font-bold rounded-lg shadow-sm transition">
                Register Vehicle in Fleet
            </button>
        </div>
    </form>

</div>
@endsection
