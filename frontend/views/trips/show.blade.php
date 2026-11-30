@extends('layouts.app')
@section('title', 'Trip Details')
@section('page-title', 'Trip #'.substr((string)$trip->getKey(), -7))

@section('content')
<div class="max-w-4xl space-y-5">
    <a href="{{ route('trips.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">← All trips</a>
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div><h2 class="text-xl font-semibold text-slate-900">{{ $trip->route_details['origin'] ?? 'Origin' }} → {{ $trip->route_details['destination'] ?? 'Destination' }}</h2><p class="text-sm text-slate-500">Scheduled departure: {{ $trip->scheduled_time?->format('d M Y, H:i') }}</p>
                @if($trip->scheduled_end_time)
                    <p class="text-sm text-slate-500">Planned arrival: {{ $trip->scheduled_end_time->format('d M Y, H:i') }}</p>
                @endif
            </div>
            <span class="rounded-full bg-blue-100 px-4 py-1.5 text-sm font-semibold text-blue-800">{{ $trip->status }}</span>
        </div>
        <dl class="grid grid-cols-1 gap-5 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">Vehicle</dt><dd class="mt-1 font-semibold">{{ $trip->vehicle?->plate_number ?? 'N/A' }}</dd></div>
            <div><dt class="text-slate-500">Driver</dt><dd class="mt-1 font-semibold">{{ $trip->driver?->full_name ?: ($trip->driver?->user?->name ?? 'N/A') }}</dd></div>
            <div><dt class="text-slate-500">Purpose</dt><dd class="mt-1">{{ $trip->purpose }}</dd></div>
            @if(isset($trip->route_details['distance_km']))
            <div><dt class="text-slate-500">Estimated distance</dt><dd class="mt-1 font-semibold">{{ $trip->route_details['distance_km'] }} km</dd></div>
            @endif
            @if($trip->notes)
            <div class="sm:col-span-2"><dt class="text-slate-500">Route notes</dt><dd class="mt-1 whitespace-pre-wrap">{{ $trip->notes }}</dd></div>
            @endif
            <div><dt class="text-slate-500">Trip cost</dt><dd class="mt-1">৳ {{ number_format($trip->totalCost(), 2) }}</dd></div>
        </dl>
        @if($trip->client_booking_id && auth()->user()->role === 'fleet_manager')
        <a href="{{ route('bookings.show', $trip->client_booking_id) }}" class="mt-5 inline-block text-sm font-semibold text-blue-700 hover:underline">Open related client booking →</a>
        @endif
    </div>
    @include('trips.partials.waybill')
    @includeWhen(auth()->user()?->role !== 'driver', 'trips.telematics')

    @if(in_array(auth()->user()->role, ['fleet_manager', 'driver']) && in_array($trip->status, ['Scheduled', 'In Progress']))
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="mb-3 font-semibold text-slate-900">Update trip progress</h3>
        <form action="{{ route('trips.update-status', $trip) }}" method="POST" class="flex flex-wrap items-end gap-3">
            @csrf @method('PATCH')
            <div><label for="trip-status" class="mb-1 block text-sm font-medium text-slate-700">Next status</label>
                <select id="trip-status" name="status" required class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    @if($trip->status === 'Scheduled')<option value="In Progress">In Progress / In Transit</option>@endif
                    @if($trip->status === 'In Progress')<option value="Completed">Completed / Delivered</option>@endif
                </select>
            </div>
            <button type="submit" class="rounded-lg bg-blue-700 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-800">Update progress</button>
        </form>
        <p class="mt-3 text-xs text-slate-500">Booking clients see these updates as Scheduled, In Transit, or Delivered.</p>
        @if(auth()->user()->role === 'fleet_manager' && $trip->status === 'Scheduled')
        <form action="{{ route('trips.cancel', $trip) }}" method="POST" class="mt-5 flex flex-wrap items-end gap-2 border-t border-slate-100 pt-4">@csrf @method('PATCH')<div class="flex-1"><label class="mb-1 block text-xs font-semibold text-slate-600" for="cancellation_reason">Cancellation reason</label><input id="cancellation_reason" type="text" name="cancellation_reason" maxlength="500" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div><button type="submit" class="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white">Cancel trip</button></form>
        @endif
    </div>
    @endif
</div>
@endsection
