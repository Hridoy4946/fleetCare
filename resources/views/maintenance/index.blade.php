@extends('layouts.app')
@section('title', 'Work Orders')
@section('page-title', 'Maintenance Work Orders')

@section('content')
<div class="space-y-5">
    <div class="flex items-center justify-between">
        <a href="{{ route('maintenance.create') }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-fleet-600 text-white rounded-lg hover:bg-fleet-700 transition">
            + New Work Order
        </a>
    </div>

    <x-data-table :headers="['Vehicle', 'Scope', 'Description', 'Status', 'Cost (৳)', 'Scheduled', 'Actions']">
        @forelse($workOrders as $wo)
        <tr class="hover:bg-slate-50 transition text-sm">
            <td class="px-4 py-3 font-mono font-semibold">{{ optional($wo->vehicle)->plate_number ?? '—' }}</td>
            <td class="px-4 py-3">
                <span class="text-xs font-medium px-2 py-0.5 rounded-full
                    {{ $wo->scope === 'Emergency' ? 'bg-red-100 text-red-700' : ($wo->scope === 'Corrective' ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700') }}">
                    {{ $wo->scope }}
                </span>
            </td>
            <td class="px-4 py-3 text-slate-600 max-w-xs truncate">{{ $wo->description }}</td>
            <td class="px-4 py-3"><x-status-badge :value="$wo->status" /></td>
            <td class="px-4 py-3 tabular-nums">{{ $wo->cost > 0 ? number_format($wo->cost, 2) : '—' }}</td>
            <td class="px-4 py-3 tabular-nums text-slate-500">
                {{ $wo->scheduled_date ? \Carbon\Carbon::parse($wo->scheduled_date)->format('d M Y') : '—' }}
            </td>
            <td class="px-4 py-3">
                <a href="{{ route('maintenance.show', $wo) }}" class="text-xs text-fleet-600 hover:underline font-medium">View</a>
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="7" class="px-4 py-10 text-center text-slate-400 text-sm">No work orders found.</td>
        </tr>
        @endforelse
    </x-data-table>
    <div>{{ $workOrders->links() }}</div>
</div>
@endsection

