@extends('layouts.app')

@section('title', 'New Work Order')
@section('page-title', 'Create Work Order')

@section('content')
<div class="max-w-3xl mx-auto">
    <div class="bg-white border rounded-xl p-6">
        <h2 class="text-lg font-semibold mb-5">New work order</h2>

        @if($errors->any())
            <div class="mb-5 rounded-lg bg-red-50 p-4 text-red-700">
                <ul class="list-disc pl-5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
<form method="POST"
              action="{{ route('maintenance.store') }}"
              class="space-y-5">
            @csrf
            <div><label class="block text-sm">Estimated TOTAL cost including parts (BDT)</label>
            <input class="w-full border rounded p-2" type="number" name="estimated_cost" min="0" max="100000000" step="0.01" value="{{ old('estimated_cost', 0) }}" required></div>

            <div>
                <label for="vehicle_id" class="block text-sm mb-1">
                    Vehicle
                </label>

                <select id="vehicle_id"
                        name="vehicle_id"
                        required
                        class="w-full border rounded p-2">
                    <option value="">Choose a vehicle</option>

                    @foreach($vehicles as $vehicle)
                        <option
                            value="{{ $vehicle->getKey() }}"
                            @selected(
                                (string) old('vehicle_id') ===
                                (string) $vehicle->getKey()
                            )
                        >
                            {{ $vehicle->plate_number }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="scope" class="block text-sm mb-1">
                    Maintenance type
                </label>

                <select id="scope"
                        name="scope"
                        required
                        class="w-full border rounded p-2">
                    @foreach($scopes as $scope)
                        <option value="{{ $scope }}"
                                @selected(old('scope') === $scope)>
                            {{ $scope }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="description" class="block text-sm mb-1">
                    Description
                </label>

                <textarea id="description"
                          name="description"
                          rows="4"
                          maxlength="1000"
                          required
                          class="w-full border rounded p-2"
                >{{ old('description') }}</textarea>
            </div>

            <div>
                <label for="labor_cost" class="block text-sm mb-1">
                    Labor cost (BDT)
                </label>

                <input id="labor_cost"
                       name="labor_cost"
                       type="number"
                       min="0"
                       max="100000000"
                       step="0.01"
                       value="{{ old('labor_cost', 0) }}"
                       class="w-full border rounded p-2">

                <p class="mt-1 text-xs text-slate-500">
                    Parts costs will be added when parts are issued.
                </p>
            </div>

            <div class="flex gap-4 items-center">
                <button type="submit"
                        class="bg-blue-700 text-white px-4 py-2 rounded">
                    Create work order
                </button>

                <a href="{{ route('maintenance.index') }}"
                   class="text-sm text-slate-600">
                    Cancel
                </a>
            </div>
        </form>
@endif
    </div>
</div>
@endsection
