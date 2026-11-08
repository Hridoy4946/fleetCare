@extends('layouts.app')
@section('title', $isManager ? 'Client Booking Queue' : 'My Bookings')
@section('page-title', $isManager ? 'Client Booking Queue' : 'My Transport Bookings')

@section('content')
<div class="max-w-6xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-slate-900">{{ $isManager ? 'Transport requests awaiting review and dispatch' : 'Request transport and track your deliveries' }}</h2>
            <p class="text-sm text-slate-500 mt-1">{{ $isManager ? 'Approve or reject requests, then assign vehicles and drivers.' : 'Only requests submitted by your account are visible here.' }}</p>
        </div>
        @unless($isManager)
        <a href="{{ route('bookings.create') }}" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-blue-800">+ New Booking</a>
        @endunless
    </div>

    <form method="GET" action="{{ route('bookings.index') }}" class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4">
        <label for="booking-status" class="text-sm font-medium text-slate-700">Filter by status</label>
        <select id="booking-status" name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="">All requests</option>
            @foreach(\App\Models\ClientBooking::STATUSES as $status)
            <option value="{{ $status }}" @selected($statusFilter === $status)>{{ $status }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-medium text-white">Apply</button>
        @if($statusFilter)<a href="{{ route('bookings.index') }}" class="text-sm text-blue-700 hover:underline">Clear filter</a>@endif
    </form>

    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-100 text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-600"><tr>
                <th class="px-5 py-3">Request</th>
                @if($isManager)<th class="px-5 py-3">Client</th>@endif
                <th class="px-5 py-3">Pickup → Drop-off</th>
                <th class="px-5 py-3">Departure window</th>
                <th class="px-5 py-3">Request status</th>
                <th class="px-5 py-3">Action</th>
            </tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($bookings as $booking)
                <tr class="hover:bg-slate-50">
                    <td class="px-5 py-4 font-medium text-slate-800">#{{ substr((string)$booking->getKey(), -7) }}<div class="text-xs text-slate-400">{{ $booking->created_at?->format('d M Y') }}</div></td>
                    @if($isManager)<td class="px-5 py-4">{{ $booking->client?->name ?? 'Unknown client' }}<div class="text-xs text-slate-500">{{ $booking->department }}</div></td>@endif
                    <td class="px-5 py-4 text-slate-700"><div class="font-medium">{{ $booking->pickup_location }}</div><div class="text-slate-500">→ {{ $booking->dropoff_location }}</div></td>
                    <td class="px-5 py-4 whitespace-nowrap text-slate-600">{{ $booking->requested_start?->format('d M, H:i') }}<div class="text-xs text-slate-400">to {{ $booking->requested_end?->format('d M, H:i') }}</div></td>
                    <td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $booking->status === 'Approved' ? 'bg-blue-100 text-blue-700' : ($booking->status === 'Assigned' ? 'bg-emerald-100 text-emerald-700' : ($booking->status === 'Rejected' || $booking->status === 'Cancelled' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700')) }}">{{ $booking->status }}</span></td>
                    <td class="px-5 py-4"><a class="font-semibold text-blue-700 hover:underline" href="{{ route('bookings.show', $booking) }}">{{ $isManager ? 'Review / View' : 'Track / View' }}</a></td>
                </tr>
                @empty
                <tr><td colspan="{{ $isManager ? 6 : 5 }}" class="px-6 py-14 text-center text-slate-500">{{ $isManager ? 'No matching client requests.' : 'You have no bookings yet. Create a transport request to begin.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $bookings->links() }}
</div>
@endsection
