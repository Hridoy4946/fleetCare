@extends('layouts.app')

@section('title', 'Trip Dispatch')
@section('page-title', 'Dispatch a Trip')

@section('content')
<div class="max-w-2xl">
    <form method="POST" action="{{ route('trips.store-dispatch') }}" class="space-y-6">
        @csrf
        @if($booking)
        <input type="hidden" name="client_booking_id" value="{{ $booking->getKey() }}">
        <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
            <p class="font-semibold">Approved booking #{{ substr((string)$booking->getKey(), -7) }}</p>
            <p class="mt-1">{{ $booking->pickup_location }} → {{ $booking->dropoff_location }}</p>
            <p class="mt-1">Requested departure window: {{ $booking->requested_start->format('d M Y, H:i') }} to {{ $booking->requested_end->format('d M Y, H:i') }}.</p>
            <p class="mt-1 text-xs">This trip uses the route and purpose from the approved request.</p>
        </div>
        @endif

        {{-- Dispatch eligibility errors --}}
        @if($errors->has('dispatch'))
        <div class="px-4 py-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-sm">
            <p class="font-semibold mb-1">Dispatch not permitted:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->get('dispatch') as $msg)
                    @foreach((array)$msg as $line)
                        <li>{{ $line }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
        @endif

        <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-800">Assignment</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Vehicle *</label>
                    <select name="vehicle_id" required
                            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none @error('vehicle_id') border-red-400 @enderror">
                        <option value="">— Select vehicle —</option>
                        @foreach($vehicles as $v)
                        <option value="{{ $v->getKey() }}" {{ old('vehicle_id') == $v->getKey() ? 'selected' : '' }}>
                            {{ $v->plate_number }} ({{ $v->make }} {{ $v->model }})
                        </option>
                        @endforeach
                    </select>
                    @error('vehicle_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Driver *</label>
                    <select name="driver_id" required
                            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none @error('driver_id') border-red-400 @enderror">
                        <option value="">— Select driver —</option>
                        @foreach($drivers as $d)
                        <option value="{{ $d->getKey() }}" {{ old('driver_id') == $d->getKey() ? 'selected' : '' }}>
                            {{ $d->full_name ?: ($d->user?->name ?? 'Driver #'.$d->employee_id) }} ({{ $d->license_number }})
                        </option>
                        @endforeach
                    </select>
                    @error('driver_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="scheduled_time" class="mb-1 block text-sm font-medium text-slate-700">Scheduled departure *</label>
                    <input id="scheduled_time" type="datetime-local" name="scheduled_time" required
                           value="{{ old('scheduled_time', $booking?->requested_start?->format('Y-m-d\TH:i')) }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    @error('scheduled_time')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="scheduled_end_time" class="mb-1 block text-sm font-medium text-slate-700">Planned arrival *</label>
                    <input id="scheduled_end_time" type="datetime-local" name="scheduled_end_time" required
                           value="{{ old('scheduled_end_time') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                    @error('scheduled_end_time')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <p class="text-xs text-slate-500">Times use {{ config('app.timezone') }}.</p>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Trip Purpose *</label>
                <input type="text" name="purpose" value="{{ $booking ? $booking->purpose : old('purpose') }}" @if($booking) readonly @endif placeholder="e.g. Executive airport transfer"
                       class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" required />
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm ring-1 ring-slate-200 p-6 space-y-4">
            <h2 class="text-base font-semibold text-slate-800">Route Details</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Origin *</label>
                    <input type="text" name="route_details[origin]" value="{{ $booking ? $booking->pickup_location : old('route_details.origin') }}" @if($booking) readonly @endif
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" required />
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Destination *</label>
                    <input type="text" name="route_details[destination]" value="{{ $booking ? $booking->dropoff_location : old('route_details.destination') }}" @if($booking) readonly @endif
                           class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" required />
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Estimated Distance (km)</label>
                <input type="number" name="route_details[distance_km]" value="{{ old('route_details.distance_km') }}"
                       step="0.1" min="0"
                       class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none w-40" />
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Notes</label>
                <textarea name="notes" rows="2"
                          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none resize-none"
                          placeholder="Any special instructions…">{{ old('notes') }}</textarea>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button type="submit"
                    class="px-6 py-2 text-sm font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition shadow-sm">
                ✓ Dispatch Trip
            </button>
            <a href="{{ $booking ? route('bookings.show', $booking) : route('trips.index') }}" class="text-sm text-slate-600 hover:text-slate-800 font-medium">Cancel</a>
        </div>
    </form>
</div>
@endsection
