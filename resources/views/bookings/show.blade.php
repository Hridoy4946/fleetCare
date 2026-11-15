@extends('layouts.app')
@section('title', 'Booking Details')
@section('page-title', 'Booking #'.substr((string)$booking->getKey(), -7))

@section('content')
<div class="max-w-5xl space-y-6">
    <a href="{{ route('bookings.index') }}" class="text-sm font-semibold text-blue-700 hover:underline">← {{ $isManager ? 'Back to booking queue' : 'Back to my bookings' }}</a>

    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
            <div><div class="text-xs font-semibold uppercase tracking-widest text-slate-500">Delivery tracking</div><h2 class="mt-1 text-2xl font-bold text-slate-900">{{ $trackingStatus }}</h2><p class="mt-1 text-sm text-slate-500">Request status: <strong>{{ $booking->status }}</strong> · Submitted {{ $booking->created_at?->format('d M Y, H:i') }}</p></div>
            <span class="rounded-full px-4 py-2 text-sm font-semibold {{ $trackingStatus === 'Delivered' ? 'bg-emerald-100 text-emerald-800' : (in_array($trackingStatus, ['Rejected', 'Cancelled', 'Failed', 'Assignment Unavailable']) ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800') }}">{{ $trackingStatus }}</span>
        </div>
        @if($booking->status === 'Assigned' && $trip)
        <div class="mt-5 grid grid-cols-4 gap-1 text-center text-xs font-medium sm:text-sm">
            @php($steps = ['Scheduled', 'In Transit', 'Delivered'])
            @php($activeStep = array_search($trackingStatus, $steps, true))
            @foreach($steps as $i => $step)
            <div class="rounded-lg px-2 py-3 {{ $activeStep !== false && $i <= $activeStep ? 'bg-blue-700 text-white' : 'bg-slate-100 text-slate-500' }}">{{ $step }}</div>
            @endforeach
            <div class="rounded-lg px-2 py-3 {{ $trackingStatus === 'Failed' ? 'bg-red-600 text-white' : 'bg-slate-100 text-slate-500' }}">Failed</div>
        </div>
        @elseif($booking->status === 'Pending')
        <p class="mt-5 rounded-lg bg-amber-50 p-4 text-sm text-amber-800">Your request is waiting for Fleet Manager review.</p>
        @elseif($booking->status === 'Approved')
        <p class="mt-5 rounded-lg bg-blue-50 p-4 text-sm text-blue-800">Approved. A Fleet Manager will assign a vehicle and driver.</p>
        @elseif($booking->status === 'Rejected')
        <p class="mt-5 rounded-lg bg-red-50 p-4 text-sm text-red-800">Reason: {{ $booking->rejection_reason }}</p>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <h3 class="mb-4 font-bold text-slate-900">Transport request details</h3>
            <dl class="grid grid-cols-1 gap-x-6 gap-y-5 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">Pickup</dt><dd class="mt-1 font-semibold text-slate-900">{{ $booking->pickup_location }}</dd></div>
                <div><dt class="text-slate-500">Drop-off</dt><dd class="mt-1 font-semibold text-slate-900">{{ $booking->dropoff_location }}</dd></div>
                <div><dt class="text-slate-500">Earliest departure</dt><dd class="mt-1 text-slate-800">{{ $booking->requested_start?->format('d M Y, h:i A') }}</dd></div>
                <div><dt class="text-slate-500">Latest departure</dt><dd class="mt-1 text-slate-800">{{ $booking->requested_end?->format('d M Y, h:i A') }}</dd></div>
                <div><dt class="text-slate-500">Load size</dt><dd class="mt-1 text-slate-800">{{ $booking->load_size }}</dd></div>
                <div><dt class="text-slate-500">Passengers</dt><dd class="mt-1 text-slate-800">{{ $booking->passenger_count ?? 'Not specified' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-slate-500">Purpose</dt><dd class="mt-1 text-slate-800">{{ $booking->purpose }}</dd></div>
                @if($booking->special_instructions)<div class="sm:col-span-2"><dt class="text-slate-500">Special instructions</dt><dd class="mt-1 whitespace-pre-line text-slate-800">{{ $booking->special_instructions }}</dd></div>@endif
                @if($booking->contact_phone)<div><dt class="text-slate-500">Contact</dt><dd class="mt-1 text-slate-800">{{ $booking->contact_phone }}</dd></div>@endif
                @if($isManager)<div><dt class="text-slate-500">Requested by</dt><dd class="mt-1 text-slate-800">{{ $booking->client?->name }} ({{ $booking->department }})</dd></div>@endif
            </dl>
        </section>

        <aside class="space-y-6">
            @if($trip)
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="font-bold text-slate-900">Assigned transport</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-slate-500">Vehicle plate</dt><dd class="font-semibold text-slate-800">{{ $trip->vehicle?->plate_number ?? 'Unavailable' }}</dd></div>
                    <div><dt class="text-slate-500">Assigned driver</dt><dd class="font-semibold text-slate-800">{{ $trip->driver?->user?->name ?? 'Unavailable' }}</dd></div>
                    <div><dt class="text-slate-500">Departure</dt><dd class="text-slate-800">{{ $trip->scheduled_time?->format('d M Y, H:i') }}</dd></div>
                    <div><dt class="text-slate-500">Trip status</dt><dd class="font-semibold text-slate-800">{{ $trip->status }}</dd></div>
                </dl>
                @if($isManager)<a href="{{ route('trips.show', $trip) }}" class="mt-4 inline-block text-sm font-semibold text-blue-700 hover:underline">Manage trip →</a>@endif
                <p class="mt-3 text-xs text-slate-500">Refresh this page for the latest delivery status. Tracking uses trip progress, not live GPS.</p>
            </section>
            @endif

            @if($isManager && in_array($booking->status, ['Pending','Approved']))
            <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="font-bold text-slate-900">Fleet Manager actions</h3>
                @if($booking->status === 'Pending')
                <form method="POST" action="{{ route('bookings.approve', $booking) }}">@csrf @method('PATCH')<button class="w-full rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Approve request</button></form>
                @endif
                @if($booking->status === 'Approved')
                <a href="{{ route('trips.dispatch', ['booking_id' => $booking->getKey()]) }}" class="block rounded-lg bg-blue-700 px-4 py-2 text-center text-sm font-semibold text-white hover:bg-blue-800">Assign vehicle &amp; driver</a>
                @endif
                <form method="POST" action="{{ route('bookings.reject', $booking) }}">@csrf @method('PATCH')<label for="rejection_reason" class="mb-1 block text-xs font-semibold text-slate-600">Reason to reject</label><textarea id="rejection_reason" name="rejection_reason" maxlength="500" rows="2" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Required for rejection">{{ old('rejection_reason') }}</textarea><button class="mt-2 w-full rounded-lg border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Reject request</button></form>
            </section>
            @endif
            @if($isClient && $booking->status === 'Pending')
            <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Cancel this pending request?')">@csrf @method('PATCH')<button class="w-full rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Cancel my request</button></form>
            @endif
        </aside>
    </div>

    <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
        <h3 class="mb-4 font-bold text-slate-900">Activity timeline</h3>
        <ol class="space-y-4 border-l-2 border-blue-100 pl-5">
            @foreach(($booking->status_history ?? []) as $event)
            <li class="relative"><span class="absolute -left-[26px] top-1 h-3 w-3 rounded-full bg-blue-600 ring-4 ring-white"></span><div class="font-semibold text-sm text-slate-800">{{ $event['event'] ?? 'Updated' }}</div><div class="text-xs text-slate-500">{{ isset($event['at']) ? \Carbon\Carbon::parse($event['at'])->format('d M Y, H:i') : '—' }}</div>@if(!empty($event['detail']))<p class="mt-1 text-sm text-slate-600">{{ $event['detail'] }}</p>@endif</li>
            @endforeach
        </ol>
    </section>
</div>
@endsection
