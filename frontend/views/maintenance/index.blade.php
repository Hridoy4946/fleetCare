@extends('layouts.app')

@section('title', 'Maintenance')
@section('page-title', 'Maintenance & Work Orders')

@section('content')
<div class="space-y-5">
<form method="GET" class="flex gap-3"><select name="status" class="border rounded p-2"><option value="">All statuses</option>@foreach($statuses as $status)<option @selected(request('status')===$status)>{{ $status }}</option>@endforeach</select><button class="bg-blue-700 text-white p-2 rounded">Filter</button></form>
    <div class="flex items-center justify-between">
@if(in_array(auth()->user()?->role, ['super_admin','fleet_manager','maintenance_staff','manager','admin'], true))
        <a href="{{ route('maintenance.create') }}" class="px-4 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold">+ New Work Order</a>
@endif
    </div>

    <x-data-table :headers="['Vehicle', 'Scope', 'Description', 'Status', 'Cost', 'Actions']">
        @forelse($workOrders as $wo)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 font-mono font-semibold">{{ optional($wo->vehicle)->plate_number ?? '—' }}</td>
            <td class="px-4 py-3">{{ $wo->scope }}</td>
            <td class="px-4 py-3 truncate max-w-xs">{{ $wo->description }}</td>
            <td class="px-4 py-3"><x-status-badge :value="$wo->status" /></td>
            <td class="px-4 py-3">{{ $wo->cost > 0 ? '৳ '.number_format($wo->cost, 2) : '—' }}</td>
            <td class="px-4 py-3">
                <a href="{{ route('maintenance.show', $wo) }}" class="text-xs text-fleet-600 hover:underline">View</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="6" class="px-4 py-8 text-center text-slate-400">No work orders recorded.</td>
        </tr>
        @endforelse
    </x-data-table>
    {{ $workOrders->links() }}
</div>
@endsection
