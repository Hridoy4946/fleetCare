{{-- Feature 7 — Log a fuel fill. Mobile-first: built to be filled in one-handed at the pump. --}}
@extends('layouts.app')

@section('title', 'Log Fuel')
@section('page-title', 'Log a Fuel Fill')

@push('head')
    {{-- The shared sidebar is fixed at 16rem wide; hide it on phones so the form gets the full screen. --}}
    <style>
        @media (max-width: 767px) { #sidebar { display: none; } }
        [x-cloak] { display: none !important; }
    </style>
@endpush

@section('content')
@php
    $vehicleOptions = $vehicles->map(fn ($vehicle) => [
        'id'    => (string) $vehicle->getKey(),
        'label' => trim($vehicle->plate_number.' · '.$vehicle->make.' '.$vehicle->model),
        'tank'  => $vehicle->fuel_capacity_l ? (float) $vehicle->fuel_capacity_l : null,
        'fuel'  => $vehicle->fuel_type,
    ])->values();

    $tripOptions = $activeTrips->map(fn ($trip) => [
        'id'         => (string) $trip->getKey(),
        'vehicle_id' => (string) $trip->vehicle_id,
        'driver_id'  => (string) $trip->driver_id,
        'label'      => ($trip->route_details['origin'] ?? 'Start').' → '.($trip->route_details['destination'] ?? 'Destination'),
    ])->values();

    $formConfig = [
        'isManager'     => $isManager,
        'vehicleId'     => (string) old('vehicle_id', $currentTrip ? (string) $currentTrip->vehicle_id : ''),
        'driverId'      => (string) old('driver_id', ''),
        'tripId'        => (string) old('trip_id', $currentTrip ? (string) $currentTrip->getKey() : ''),
        'odometer'      => (string) old('odometer', ''),
        'liters'        => (string) old('liters', ''),
        'cost'          => (string) old('cost', ''),
        'vehicles'      => $vehicleOptions,
        'trips'         => $tripOptions,
        'lastOdometers' => (object) $lastOdometers,
    ];

    $field = 'block w-full h-14 rounded-xl border border-slate-300 bg-white px-4 text-lg text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-fleet-500';
    $label = 'block text-sm font-semibold text-slate-700 mb-1.5';
@endphp

<div class="mx-auto max-w-lg pb-4">
    <a href="{{ route('fleet.fuel-logs.index') }}"
       class="mb-4 inline-flex items-center gap-1 py-2 text-sm font-medium text-fleet-700 hover:underline">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        {{ $isManager ? 'Back to fuel ledger' : 'My fuel logs' }}
    </a>

    <form method="POST" action="{{ route('fleet.fuel-logs.store') }}"
          x-data="fuelLogForm(@js($formConfig))" @submit="submitting = true" class="space-y-5">
        @csrf

        {{-- Vehicle --}}
        <div>
            <label for="vehicle_id" class="{{ $label }}">Vehicle</label>
            <select id="vehicle_id" name="vehicle_id" x-model="vehicleId" required
                    class="{{ $field }} @error('vehicle_id') border-red-400 @enderror">
                <option value="">Select vehicle…</option>
                @foreach ($vehicleOptions as $option)
                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                @endforeach
            </select>
            @error('vehicle_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <p class="mt-1 text-xs text-slate-500" x-show="vehicle" x-cloak>
                <span x-text="vehicle?.fuel"></span><span x-show="vehicle?.tank"> · tank <span x-text="vehicle?.tank"></span> L</span>
            </p>
        </div>

        @if ($isManager)
            {{-- Driver (managers log on behalf of a driver) --}}
            <div>
                <label for="driver_id" class="{{ $label }}">Driver</label>
                <select id="driver_id" name="driver_id" x-model="driverId" required
                        class="{{ $field }} @error('driver_id') border-red-400 @enderror">
                    <option value="">Select driver…</option>
                    @foreach ($drivers as $driver)
                        <option value="{{ $driver->getKey() }}">{{ $driverLabels[(string) $driver->getKey()] ?? $driver->employee_id }}</option>
                    @endforeach
                </select>
                @error('driver_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            {{-- Trip (optional; only trips in progress for the chosen vehicle) --}}
            <div x-show="tripsForVehicle.length > 0" x-cloak>
                <label for="trip_id" class="{{ $label }}">Trip <span class="font-normal text-slate-400">(optional)</span></label>
                <select id="trip_id" name="trip_id" x-model="tripId" @change="useTripDriver()"
                        class="{{ $field }} @error('trip_id') border-red-400 @enderror">
                    <option value="">Not linked to a trip</option>
                    <template x-for="trip in tripsForVehicle" :key="trip.id">
                        <option :value="trip.id" x-text="trip.label" :selected="trip.id === tripId"></option>
                    </template>
                </select>
                @error('trip_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        @else
            {{-- Drivers: fill is linked to their trip in progress on this vehicle, if any --}}
            <input type="hidden" name="trip_id" :value="tripId">
            <p x-show="tripId" x-cloak class="rounded-lg bg-fleet-50 px-4 py-3 text-sm text-fleet-800">
                Linked to your current trip: <span class="font-semibold" x-text="currentTripLabel"></span>
            </p>
            @error('trip_id')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        @endif

        {{-- Odometer --}}
        <div>
            <label for="odometer" class="{{ $label }}">Odometer reading (km)</label>
            <input id="odometer" name="odometer" type="number" inputmode="decimal" step="0.1" required
                   x-model="odometer" :min="minOdometer" enterkeyhint="next" autocomplete="off"
                   placeholder="e.g. 61240"
                   class="{{ $field }} tabular-nums @error('odometer') border-red-400 @enderror"
                   :class="odometerTooLow && 'border-red-400 ring-2 ring-red-200'">
            @error('odometer')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            <p class="mt-1 text-sm" x-show="lastOdometer !== null" x-cloak
               :class="odometerTooLow ? 'text-red-600 font-medium' : 'text-slate-500'">
                Previous fill: <span class="tabular-nums" x-text="formatKm(lastOdometer)"></span> km.
                <span x-show="odometerTooLow">Enter a higher reading.</span>
                <span x-show="distance !== null"><span class="tabular-nums" x-text="distance"></span> km since then.</span>
            </p>
        </div>

        {{-- Litres + cost side by side even on phones --}}
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label for="liters" class="{{ $label }}">Litres</label>
                <input id="liters" name="liters" type="number" inputmode="decimal" step="0.01" min="0.01" required
                       x-model="liters" enterkeyhint="next" autocomplete="off" placeholder="0.00"
                       class="{{ $field }} tabular-nums @error('liters') border-red-400 @enderror">
                @error('liters')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="cost" class="{{ $label }}">Total paid (BDT)</label>
                <input id="cost" name="cost" type="number" inputmode="decimal" step="0.01" min="0.01" required
                       x-model="cost" enterkeyhint="done" autocomplete="off" placeholder="0.00"
                       class="{{ $field }} tabular-nums @error('cost') border-red-400 @enderror">
                @error('cost')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>
        <p class="-mt-3 text-sm text-slate-500" x-show="pricePerLiter" x-cloak>
            <span class="tabular-nums" x-text="pricePerLiter"></span> BDT per litre
        </p>

        @if ($isManager)
            <div>
                <label for="logged_at" class="{{ $label }}">Fill date &amp; time</label>
                <input id="logged_at" name="logged_at" type="datetime-local"
                       value="{{ old('logged_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}"
                       class="{{ $field }} @error('logged_at') border-red-400 @enderror">
                @error('logged_at')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>
        @endif

        {{-- Optional details --}}
        <details class="rounded-xl bg-white px-4 py-1 shadow-sm ring-1 ring-slate-200" @if ($errors->hasAny(['fuel_station', 'receipt_reference', 'notes'])) open @endif>
            <summary class="cursor-pointer py-3 text-sm font-semibold text-slate-700">More details (optional)</summary>
            <div class="space-y-4 pb-4">
                <div>
                    <label for="fuel_station" class="{{ $label }}">Fuel station</label>
                    <input id="fuel_station" name="fuel_station" type="text" maxlength="120" value="{{ old('fuel_station') }}"
                           placeholder="e.g. Padma Oil, Kanchpur" class="{{ $field }}">
                    @error('fuel_station')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="receipt_reference" class="{{ $label }}">Receipt number</label>
                    <input id="receipt_reference" name="receipt_reference" type="text" maxlength="60" value="{{ old('receipt_reference') }}"
                           class="{{ $field }}">
                    @error('receipt_reference')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="notes" class="{{ $label }}">Notes</label>
                    <textarea id="notes" name="notes" rows="3" maxlength="500"
                              class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base shadow-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">{{ old('notes') }}</textarea>
                    @error('notes')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </details>

        {{-- Submit stays reachable above the phone keyboard --}}
        <div class="sticky bottom-0 -mx-1 bg-slate-100/95 px-1 pb-2 pt-3 backdrop-blur">
            <button type="submit"
                    class="flex h-14 w-full items-center justify-center rounded-xl bg-emerald-600 text-lg font-semibold text-white shadow-md
                           hover:bg-emerald-700 active:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="submitting">
                <span x-text="submitting ? 'Saving…' : 'Save fuel log'">Save fuel log</span>
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    function fuelLogForm(config) {
        return {
            ...config,
            submitting: false,

            init() {
                // Keep the trip consistent with the chosen vehicle.
                this.$watch('vehicleId', () => {
                    const trips = this.tripsForVehicle;
                    if (!trips.some(trip => trip.id === this.tripId)) {
                        this.tripId = config.isManager ? '' : (trips[0]?.id ?? '');
                    }
                });
            },

            get vehicle() {
                return this.vehicles.find(vehicle => vehicle.id === this.vehicleId) ?? null;
            },
            get tripsForVehicle() {
                return this.trips.filter(trip => trip.vehicle_id === this.vehicleId);
            },
            get currentTripLabel() {
                return this.trips.find(trip => trip.id === this.tripId)?.label ?? '';
            },
            get lastOdometer() {
                return this.lastOdometers[this.vehicleId] ?? null;
            },
            get minOdometer() {
                return this.lastOdometer === null ? 0.1 : (Math.floor(this.lastOdometer * 10) + 1) / 10;
            },
            get odometerTooLow() {
                const reading = parseFloat(this.odometer);
                return this.lastOdometer !== null && !Number.isNaN(reading) && reading <= this.lastOdometer;
            },
            get distance() {
                const reading = parseFloat(this.odometer);
                return this.lastOdometer !== null && reading > this.lastOdometer
                    ? (reading - this.lastOdometer).toFixed(1)
                    : null;
            },
            get pricePerLiter() {
                const liters = parseFloat(this.liters);
                const cost = parseFloat(this.cost);
                return liters > 0 && cost > 0 ? (cost / liters).toFixed(2) : null;
            },

            useTripDriver() {
                const trip = this.trips.find(trip => trip.id === this.tripId);
                if (trip) this.driverId = trip.driver_id;
            },
            formatKm(value) {
                return Number(value).toLocaleString(undefined, { maximumFractionDigits: 1 });
            },
        };
    }
</script>
@endpush
