@extends('layouts.app')
@section('title', 'Trip History')
@section('page-title', 'Trip History')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <a href="{{ route('trips.dispatch') }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition">
            + Dispatch New Trip
        </a>
    </div>

    <x-data-table :headers="['Vehicle', 'Driver', 'Route', 'Scheduled', 'Status', 'Cost (৳)', 'Actions']">
        @forelse($trips as $trip)
        <tr class="hover:bg-slate-50 transition text-sm">
            <td class="px-4 py-3 font-mono font-semibold">{{ optional($trip->vehicle)->plate_number ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-600">{{ optional(optional($trip->driver)->user)->name ?? '—' }}</td>
            <td class="px-4 py-3 text-slate-600">
                {{ $trip->route_details['origin'] ?? '?' }} → {{ $trip->route_details['destination'] ?? '?' }}
            </td>
            <td class="px-4 py-3 text-slate-500 tabular-nums">
                {{ \Carbon\Carbon::parse($trip->scheduled_time)->format('d M Y, H:i') }}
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

