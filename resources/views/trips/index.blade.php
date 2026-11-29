@extends('layouts.app')
@section('title', $isManager ? 'Trip Dispatch Dashboard' : 'Trip History')
@section('page-title', $isManager ? 'Trip Dispatch Dashboard' : 'Trip History')

@section('content')
<div class="space-y-5">
    @if($isManager)
    <div class="flex flex-wrap items-center gap-3">
        <a href="{{ route('trips.dispatch') }}"
           class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">
            + Dispatch new trip
        </a>
        <a href="{{ route('bookings.index') }}" class="text-sm font-medium text-fleet-700 hover:underline">Review client bookings</a>
    </div>
    @endif

    <form method="GET" action="{{ route('trips.index') }}" class="flex flex-wrap items-end gap-4 rounded-xl bg-white p-4 ring-1 ring-slate-200">
        <div>
            <label for="status" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
            <select id="status" name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">All statuses</option>
                @foreach($statuses as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="from" class="mb-1 block text-sm font-medium text-slate-700">Departure from</label>
            <input id="from" type="date" name="from" value="{{ request('from') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
        </div>
        <div>
            <label for="to" class="mb-1 block text-sm font-medium text-slate-700">Departure through</label>
            <input id="to" type="date" name="to" value="{{ request('to') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
        </div>
        <button class="rounded-lg bg-fleet-700 px-4 py-2 text-sm font-semibold text-white">Apply filters</button>
        <a href="{{ route('trips.index') }}" class="py-2 text-sm text-slate-600 hover:underline">Clear</a>
    </form>

    <x-data-table :headers="['Vehicle', 'Driver', 'Route', 'Planned window', 'Status', 'Cost (৳)', 'Actions']">
        @forelse($trips as $trip)
        <tr class="hover:bg-slate-50 transition text-sm">
            <td class="px-4 py-3 font-mono font-semibold">{{ optional($trip->vehicle)->plate_number ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-600">{{ $trip->driver?->full_name ?: ($trip->driver?->user?->name ?? '—') }}</td>
            <td class="px-4 py-3 text-slate-600">
                {{ $trip->route_details['origin'] ?? '?' }} → {{ $trip->route_details['destination'] ?? '?' }}
            </td>
            <td class="px-4 py-3 text-slate-500 tabular-nums">
                {{ $trip->scheduled_time?->format('d M Y, H:i') ?? '—' }}
                @if($trip->scheduled_end_time)
                    <span class="block text-xs">to {{ $trip->scheduled_end_time->format('d M Y, H:i') }}</span>
                @endif
            </td>
            <td class="px-4 py-3"><x-status-badge :value="$trip->status" /></td>
            <td class="px-4 py-3 tabular-nums">{{ $trip->totalCost() > 0 ? number_format($trip->totalCost(), 2) : '—' }}</td>
            <td class="px-4 py-3">
                <a href="{{ route('trips.show', $trip) }}" class="text-xs text-fleet-600 hover:underline font-medium">View</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-sm">No trips found.</td>
        </tr>
        @endforelse
    </x-data-table>
    <div>{{ $trips->links() }}</div>
</div>
@endsection

