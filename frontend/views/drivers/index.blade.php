@extends('layouts.app')

@section('title', 'Drivers')
@section('page-title', 'Driver Roster')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <form method="GET" action="{{ route('drivers.index') }}" class="flex items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search driver…" class="border rounded-lg px-3 py-1.5 text-sm" />
            <button type="submit" class="px-4 py-1.5 text-sm bg-fleet-600 text-white rounded-lg">Filter</button>
        </form>
        <a href="{{ route('drivers.create') }}" class="px-4 py-2 text-sm bg-fleet-600 text-white rounded-lg">+ Add Driver</a>
    </div>

    <x-data-table :headers="['Employee ID', 'Name', 'License', 'License Expiry', 'Status', 'Actions']">
        @forelse($drivers as $driver)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 font-mono">{{ $driver->employee_id }}</td>
            <td class="px-4 py-3 font-medium">{{ optional($driver->user)->name ?? 'Driver' }}</td>
            <td class="px-4 py-3">{{ $driver->license_number }} (Class {{ $driver->license_class }})</td>
            <td class="px-4 py-3">{{ $driver->license_expiry ? \Carbon\Carbon::parse($driver->license_expiry)->format('d M Y') : '—' }}</td>
            <td class="px-4 py-3"><x-status-badge :value="$driver->status" /></td>
            <td class="px-4 py-3 flex gap-2">
                <a href="{{ route('drivers.show', $driver) }}" class="text-xs text-fleet-600 hover:underline">View</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="px-4 py-8 text-center text-slate-400">No drivers found.</td>
        </tr>
        @endforelse
    </x-data-table>
</div>
@endsection

