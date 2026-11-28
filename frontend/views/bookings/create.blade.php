@extends('layouts.app')
@section('title', 'New Transport Booking')
@section('page-title', 'New Transport Booking')

@section('content')
<div class="max-w-3xl">
    <div class="mb-5"><h2 class="text-lg font-semibold text-slate-900">Request a vehicle or delivery</h2><p class="text-sm text-slate-500">Your request will be reviewed by the Fleet Manager before a driver and vehicle are assigned.</p></div>
    <form action="{{ route('bookings.store') }}" method="POST" class="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div><label for="pickup_location" class="mb-1 block text-sm font-medium text-slate-700">Pickup location *</label><input id="pickup_location" name="pickup_location" value="{{ old('pickup_location') }}" maxlength="200" required placeholder="e.g. Main Office, Dhaka" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><p class="mt-1 text-xs text-slate-400">Where should the vehicle arrive?</p></div>
            <div><label for="dropoff_location" class="mb-1 block text-sm font-medium text-slate-700">Drop-off location *</label><input id="dropoff_location" name="dropoff_location" value="{{ old('dropoff_location') }}" maxlength="200" required placeholder="e.g. Chattogram Depot" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label for="requested_start" class="mb-1 block text-sm font-medium text-slate-700">Earliest departure *</label><input type="datetime-local" id="requested_start" name="requested_start" value="{{ old('requested_start') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label for="requested_end" class="mb-1 block text-sm font-medium text-slate-700">Latest departure *</label><input type="datetime-local" id="requested_end" name="requested_end" value="{{ old('requested_end') }}" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><p class="mt-1 text-xs text-slate-400">Departure must occur inside this window.</p></div>
            <div><label for="load_size" class="mb-1 block text-sm font-medium text-slate-700">Load size / cargo details *</label><input id="load_size" name="load_size" value="{{ old('load_size') }}" maxlength="120" required placeholder="e.g. 5 boxes / 250 kg / 3 passengers" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label for="passenger_count" class="mb-1 block text-sm font-medium text-slate-700">Passengers (optional)</label><input type="number" min="0" max="100" id="passenger_count" name="passenger_count" value="{{ old('passenger_count') }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div class="sm:col-span-2"><label for="purpose" class="mb-1 block text-sm font-medium text-slate-700">Booking purpose *</label><input id="purpose" name="purpose" value="{{ old('purpose') }}" maxlength="300" required placeholder="e.g. Deliver IT equipment to branch office" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div><label for="contact_phone" class="mb-1 block text-sm font-medium text-slate-700">Contact phone (optional)</label><input id="contact_phone" name="contact_phone" value="{{ old('contact_phone') }}" maxlength="30" placeholder="e.g. +8801..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
            <div class="sm:col-span-2"><label for="special_instructions" class="mb-1 block text-sm font-medium text-slate-700">Special instructions (optional)</label><textarea id="special_instructions" name="special_instructions" rows="3" maxlength="1000" placeholder="Loading instructions, access restrictions, etc." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('special_instructions') }}</textarea></div>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5"><button type="submit" class="rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-blue-800">Submit Request</button><a href="{{ route('bookings.index') }}" class="text-sm font-medium text-slate-600 hover:underline">Back to bookings</a></div>
    </form>
</div>
@endsection
