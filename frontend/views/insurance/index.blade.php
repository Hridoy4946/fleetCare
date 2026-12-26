@extends('layouts.app')

@section('title', 'Insurance Policies')
@section('page-title', 'Insurance Policies & Compliance')

@section('content')
<div class="space-y-5">

    {{-- Filter Bar --}}
    <form method="GET" class="flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Policy Type</label>
            <select name="policy_type" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
                <option value="">All Types</option>
                @foreach($types as $type)
                    <option value="{{ $type }}" @selected(request('policy_type') === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Status</label>
            <select name="status" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
                <option value="">All Statuses</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Vehicle</label>
            <select name="vehicle_id" class="border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500">
                <option value="">All Vehicles</option>
                @foreach($vehicles as $v)
                    <option value="{{ $v->getKey() }}" @selected(request('vehicle_id') === (string)$v->getKey())>{{ $v->plate_number }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="px-4 py-2 bg-slate-700 text-white rounded-lg text-sm font-medium hover:bg-slate-800">
            Filter
        </button>
        <a href="{{ route('insurance.index') }}" class="px-4 py-2 text-slate-600 text-sm hover:underline">Clear</a>
    </form>

    {{-- Header + Create button --}}
    <div class="flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-700">{{ $policies->total() }} polic{{ $policies->total() === 1 ? 'y' : 'ies' }} found</h2>
        @if(in_array(auth()->user()?->role, ['fleet_manager','maintenance_staff','manager','admin','super_admin'], true))
        <a href="{{ route('insurance.create') }}"
           class="px-4 py-2 bg-fleet-600 text-white rounded-lg text-sm font-semibold hover:bg-fleet-700 transition-colors">
            + New Policy
        </a>
        @endif
    </div>

    @if(session('success'))
    <div class="rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
        {{ session('success') }}
    </div>
    @endif

    {{-- Table --}}
    <x-data-table :headers="['Vehicle', 'Type', 'Policy Number', 'Provider', 'Expiry Date', 'Days Left', 'Status', 'Actions']">
        @forelse($policies as $policy)
        <tr class="hover:bg-slate-50 text-sm">
            <td class="px-4 py-3 font-mono font-semibold">
                {{ optional($policy->vehicle)->plate_number ?? '—' }}
            </td>
            <td class="px-4 py-3">{{ $policy->policy_type }}</td>
            <td class="px-4 py-3 font-mono text-xs">{{ $policy->policy_number ?? '—' }}</td>
            <td class="px-4 py-3">{{ $policy->provider ?? '—' }}</td>
            <td class="px-4 py-3">
                {{ $policy->expiry_date ? \Carbon\Carbon::parse($policy->expiry_date)->format('d M Y') : '—' }}
            </td>
            <td class="px-4 py-3">
                @php $days = $policy->daysUntilExpiry(); @endphp
                @if($days === null)
                    <span class="text-slate-400">—</span>
                @elseif($days < 0)
                    <span class="text-red-600 font-semibold">Expired {{ abs($days) }}d ago</span>
                @elseif($days <= 7)
                    <span class="text-red-600 font-semibold">{{ $days }}d</span>
                @elseif($days <= 30)
                    <span class="text-amber-600 font-semibold">{{ $days }}d</span>
                @else
                    <span class="text-green-700">{{ $days }}d</span>
                @endif
            </td>
            <td class="px-4 py-3">
                <x-status-badge :value="$policy->computed_status" />
            </td>
            <td class="px-4 py-3 space-x-2">
                <a href="{{ route('insurance.show', $policy) }}" class="text-xs text-fleet-600 hover:underline">View</a>
                @if(in_array(auth()->user()?->role, ['fleet_manager','maintenance_staff','manager','admin','super_admin'], true))
                <a href="{{ route('insurance.renew.form', $policy) }}" class="text-xs text-green-600 hover:underline">Renew</a>
                @endif
            </td>
        </tr>
        @empty
        <tr>
            <td colspan="8" class="px-4 py-8 text-center text-slate-400">
                No insurance policies found.
                @if(in_array(auth()->user()?->role, ['fleet_manager','maintenance_staff','manager','admin','super_admin'], true))
                    <a href="{{ route('insurance.create') }}" class="text-fleet-600 hover:underline">Add the first one.</a>
                @endif
            </td>
        </tr>
        @endforelse
    </x-data-table>

    {{ $policies->links() }}
</div>
@endsection
