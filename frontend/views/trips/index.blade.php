@extends('layouts.app')

@section('title', 'Trips')
@section('page-title', 'Trip History & Dispatch')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <a href="{{ route('trips.dispatch') }}" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold">+ Dispatch Trip</a>
    </div>

    <x-data-table :headers="['Vehicle', 'Driver', 'Route', 'Scheduled', 'Status', 'Cost', 'Actions']">
        @forelse($trips as $trip)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 font-mono font-semibold">{{ optional($trip->vehicle)->plate_number ?? '—' }}</td>
            <td class="px-4 py-3">{{ optional(optional($trip->driver)->user)->name ?? '—' }}</td>
            <td class="px-4 py-3">{{ $trip->route_details['origin'] ?? '?' }} &rarr; {{ $trip->route_details['destination'] ?? '?' }}</td>
            <td class="px-4 py-3">{{ \Carbon\Carbon::parse($trip->scheduled_time)->format('d M, H:i') }}</td>
            <td class="px-4 py-3"><x-status-badge :value="$trip->status" /></td>
            <td class="px-4 py-3">{{ $trip->totalCost() > 0 ? '৳ '.number_format($trip->totalCost(), 2) : '—' }}</td>
            <td class="px-4 py-3">
                <a href="{{ route('trips.show', $trip) }}" class="text-xs text-fleet-600 hover:underline">View</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-8 text-center text-slate-400">No trips recorded.</td>
        </tr>
        @endforelse
    </x-data-table>
</div>
@endsection

