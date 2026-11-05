@extends('layouts.app')
@section('title', 'Drivers')
@section('page-title', 'Driver Registry')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <form method="GET" action="{{ route('drivers.index') }}" class="flex items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search NID, license…"
                   class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none w-56" />
            <select name="status" class="border border-slate-300 rounded-lg px-3 py-1.5 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none">
                <option value="">All Statuses</option>
                @foreach($statuses as $s)
                <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ $s }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-1.5 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">Filter</button>
        </form>
        <a href="{{ route('drivers.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
            + Add Driver
        </a>
    </div>

    <x-data-table :headers="['Employee ID', 'Name', 'License No.', 'License Expiry', 'Medical Expiry', 'Status', 'Actions']">
        @forelse($drivers as $driver)
        <tr class="hover:bg-slate-50 transition text-sm">
            <td class="px-4 py-3 font-mono text-slate-700">{{ $driver->employee_id }}</td>
            <td class="px-4 py-3 font-medium text-slate-800">
                <a href="{{ route('drivers.show', $driver) }}" class="hover:text-fleet-700 hover:underline">
                    {{ optional($driver->user)->name ?? '—' }}
                </a>
            </td>
            <td class="px-4 py-3 font-mono text-slate-600">{{ $driver->license_number }}</td>
            <td class="px-4 py-3 tabular-nums {{ $driver->isLicenseExpired() ? 'text-red-600 font-semibold' : 'text-slate-600' }}">
                {{ $driver->license_expiry ? \Carbon\Carbon::parse($driver->license_expiry)->format('d M Y') : '—' }}
            </td>
            <td class="px-4 py-3 tabular-nums {{ $driver->isMedicalClearanceExpired() ? 'text-red-600 font-semibold' : 'text-slate-600' }}">
                {{ $driver->medical_clearance_expiry ? \Carbon\Carbon::parse($driver->medical_clearance_expiry)->format('d M Y') : '—' }}
            </td>
            <td class="px-4 py-3"><x-status-badge :value="$driver->status" /></td>
            <td class="px-4 py-3 flex items-center gap-2">
                <a href="{{ route('drivers.show', $driver) }}" class="text-xs text-fleet-600 hover:underline font-medium">View</a>
                <a href="{{ route('drivers.edit', $driver) }}" class="text-xs text-slate-500 hover:text-slate-700 font-medium">Edit</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-sm">No drivers found.</td>
        </tr>
        @endforelse
    </x-data-table>
    <div>{{ $drivers->links() }}</div>
</div>
@endsection

