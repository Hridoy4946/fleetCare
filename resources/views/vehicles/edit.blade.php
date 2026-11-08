@extends('layouts.app')

@section('title', 'Edit Vehicle')
@section('page-title', 'Edit Vehicle')

@section('content')
<div class="max-w-3xl">
    <form method="POST" action="{{ route('vehicles.update',$vehicle) }}" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- Section: Identity --}}
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
            <h2 class="text-base font-semibold text-slate-800 mb-4">Vehicle Identity</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Plate Number *</label>
                    <input type="text" name="plate_number" value="{{ old('plate_number',$vehicle->plate_number) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none @error('plate_number') border-red-400 @enderror"
                           placeholder="e.g. DHA-KA-45-6789" required />
                    @error('plate_number')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Engine Number *</label>
                    <input type="text" name="engine_number" value="{{ old('engine_number',$vehicle->engine_number) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"
                           required />
                    @error('engine_number')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Chassis Number *</label>
                    <input type="text" name="chassis_number" value="{{ old('chassis_number',$vehicle->chassis_number) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"
                           required />
                    @error('chassis_number')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Make *</label>
                    <input type="text" name="make" value="{{ old('make',$vehicle->make) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"
                           placeholder="e.g. Toyota" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Model *</label>
                    <input type="text" name="model" value="{{ old('model',$vehicle->model) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"
                           placeholder="e.g. HiAce" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Year *</label>
                    <input type="number" name="year" value="{{ old('year', $vehicle->year) }}"
                           min="1990" max="{{ date('Y') + 1 }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"
                           required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Department *</label>
                    <input type="text" name="department" value="{{ old('department',$vehicle->department) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none"
                           placeholder="e.g. HR & Admin" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Fuel Type *</label>
                    <select name="fuel_type"
                            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" required>
                        @foreach($fuelTypes as $type)
                        <option value="{{ $type }}" {{ old('fuel_type',$vehicle->fuel_type) === $type ? 'selected' : '' }}>{{ $type }}</option>
                        @endforeach
                    </select>
                </div>

            </div>
        </div>

        {{-- Section: Operational --}}
        <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6">
            <h2 class="text-base font-semibold text-slate-800 mb-4">Operational Details</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Lifecycle State *</label>
                    <select name="lifecycle_state"
                            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" required>
                        @foreach($lifecycleStates as $state)
                        <option value="{{ $state }}" {{ old('lifecycle_state',$vehicle->lifecycle_state) === $state ? 'selected' : '' }}>{{ $state }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Current Odometer (km) *</label>
                    <input type="number" name="odometer_km" value="{{ old('odometer_km',$vehicle->odometer_km) }}" min="0" step="0.1"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" required />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Fuel Tank Capacity (L)</label>
                    <input type="number" name="fuel_capacity_l" value="{{ old('fuel_capacity_l',$vehicle->fuel_capacity_l) }}" min="0" step="0.1"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Next Service (km)</label>
                    <input type="number" name="next_service_km" value="{{ old('next_service_km',$vehicle->next_service_km) }}" min="0" step="0.1"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div><label class="block text-sm font-medium text-slate-700 mb-1">Last Service Odometer (km)</label><input type="number" name="last_service_km" min="0" step="0.1" value="{{ old('last_service_km', $vehicle->last_service_km??'') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" /></div>
                <div><label class="block text-sm font-medium text-slate-700 mb-1">Service Interval (km)</label><input type="number" name="service_interval_km" min="1" step="1" value="{{ old('service_interval_km', $vehicle->service_interval_km??10000) }}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" /></div>
                <div><label class="block text-sm font-medium text-slate-700 mb-1">Service Interval (days)</label><input type="number" name="service_interval_days" min="1" value="{{ old('service_interval_days', $vehicle->service_interval_days??180) }}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" /></div>
                <div><label class="block text-sm font-medium text-slate-700 mb-1">Last Service Date</label><input type="date" name="last_service_date" value="{{ old('last_service_date', isset($vehicle)?$vehicle->last_service_date?->format('Y-m-d'):'') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" /></div>
                <div><label class="block text-sm font-medium text-slate-700 mb-1">Next Service Date</label><input type="date" name="next_service_date" value="{{ old('next_service_date', isset($vehicle)?$vehicle->next_service_date?->format('Y-m-d'):'') }}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" /></div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Insurance Expiry</label>
                    <input type="date" name="insurance_expiry" value="{{ old('insurance_expiry',$vehicle->insurance_expiry?->format('Y-m-d')) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Registration Expiry</label>
                    <input type="date" name="registration_expiry" value="{{ old('registration_expiry',$vehicle->registration_expiry?->format('Y-m-d')) }}"
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
                </div>

            </div>

            <div class="mt-4">
                <label class="block text-sm font-medium text-slate-700 mb-1">Notes</label>
                <textarea name="notes" rows="3"
                          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none resize-none"
                          placeholder="Any additional notes…">{{ old('notes',$vehicle->notes) }}</textarea>
            </div>
        </div>

        {{-- Form actions --}}
        <div class="flex items-center gap-3">
            <button type="submit"
                    class="px-6 py-2 text-sm font-semibold bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition shadow-sm">
                Save Vehicle
            </button>
            <a href="{{ route('vehicles.index') }}"
               class="px-4 py-2 text-sm text-slate-600 hover:text-slate-800 font-medium">Cancel</a>
        </div>

    </form>
</div>
@endsection

